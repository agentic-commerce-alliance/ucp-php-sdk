<?php

declare(strict_types=1);

namespace Ucp\Sdk\Internal\Discovery;

use Ucp\Sdk\Config\DiscoveryConfig;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Enum\PlatformPolicy;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Internal\Profile\ProfileDocumentCodec;
use Ucp\Sdk\Repository\AgentKeyDirectoryCacheRepositoryInterface;
use Ucp\Sdk\Repository\DiscoveryBudgetRepositoryInterface;
use Ucp\Sdk\Repository\PlatformProfileCacheRepositoryInterface;
use Ucp\Sdk\Repository\Record\CachedDocument;
use Ucp\Sdk\Security\UrlSafetyValidator;
use Ucp\Sdk\Security\ValidatedProfileUri;
use Ucp\Sdk\Service\ClockInterface;
use Ucp\Sdk\Service\DiscoveryHttpClientInterface;
use Ucp\Sdk\Service\DiscoveryHttpResponse;

/**
 * Fetches one JSON document a peer publishes (a platform profile or a key directory) under the
 * discovery rules of the spec (overview, "Discovery Fetch"): https only, no redirects, bounded
 * time and size, cached with a floor of 60 seconds and revalidated by ETag.
 *
 * Fetching the documents of platforms nobody listed is the expensive case, so it runs under the
 * discovery budget: a fixed number of fetches per window, and exponential backoff per URL after
 * a failure. While the budget is spent, a stale cache entry is served if there is one; without
 * one the request is told to retry later.
 *
 * @internal
 */
final class DiscoveryDocumentFetcher
{
    private const TIMEOUT_SECONDS = 5;
    private const MAX_BYTES = 1048576;

    private readonly DiscoveryHttpClientInterface $http;

    public function __construct(
        ?DiscoveryHttpClientInterface $http,
        private readonly PlatformProfileCacheRepositoryInterface|AgentKeyDirectoryCacheRepositoryInterface $cache,
        private readonly DiscoveryBudgetRepositoryInterface $budget,
        private readonly ClockInterface $clock,
        private readonly ?\Closure $dnsResolver = null,
    ) {
        $this->http = $http ?? new StreamDiscoveryHttpClient();
    }

    /**
     * @param list<string>|null $allowedHosts hosts this document may come from; null uses the configured profile hosts
     *
     * @return array<string, mixed>
     */
    public function fetch(string $uri, RuntimeConfig $config, ?array $allowedHosts = null): array
    {
        return $this->decode($this->fetchPayload($uri, $config, $allowedHosts));
    }

    /**
     * Returns the raw JSON payload after SSRF validation, caching, and budget enforcement so
     * schema validators preserve the distinction between empty JSON objects (`{}`) and arrays (`[]`).
     *
     * @param list<string>|null $allowedHosts
     */
    public function fetchPayload(string $uri, RuntimeConfig $config, ?array $allowedHosts = null): string
    {
        $validated = (new UrlSafetyValidator($config->security, $config->discovery->developmentMode, $this->dnsResolver))->validate($uri, $allowedHosts);
        $now = $this->clock->now()->getTimestamp();
        $cached = $this->cache->find($uri, $config->tenantId);

        if ($cached !== null && $cached->isFresh($now)) {
            $this->decode($cached->payload);

            return $cached->payload;
        }

        $unlisted = $this->isUnlisted($validated->host, $config, $allowedHosts);
        $staleOrNull = $this->enforceBudget($uri, $config, $unlisted, $cached, $now);

        if ($staleOrNull !== null) {
            return $staleOrNull;
        }

        return $this->fetchFromOrigin($uri, $validated, $config, $unlisted, $cached);
    }

    /**
     * @param list<string>|null $allowedHosts
     */
    private function isUnlisted(string $host, RuntimeConfig $config, ?array $allowedHosts): bool
    {
        return $config->security->platformPolicy === PlatformPolicy::All
            && ! $this->listed($host, $allowedHosts ?? $config->security->allowedProfileHosts);
    }

    /**
     * @return string|null cached payload if the budget is spent and stale cache can serve
     */
    private function enforceBudget(string $uri, RuntimeConfig $config, bool $unlisted, ?CachedDocument $cached, int $now): ?string
    {
        if (! $unlisted) {
            return null;
        }

        $retryIn = $this->budgetDelay($uri, $config->discovery, $config->tenantId, $now);

        if ($retryIn === null) {
            return null;
        }

        if ($cached !== null) {
            $this->decode($cached->payload);

            return $cached->payload;
        }

        throw new UcpProtocolException(ProtocolErrorCode::ServiceUnavailable, 'Platform discovery is rate limited; retry later.', null, $retryIn);
    }

    private function fetchFromOrigin(string $uri, ValidatedProfileUri $validated, RuntimeConfig $config, bool $unlisted, ?CachedDocument $cached): string
    {
        try {
            $response = $this->http->get(
                $uri,
                ['Accept' => 'application/json'] + ($cached?->etag !== null ? ['If-None-Match' => $cached->etag] : []),
                self::TIMEOUT_SECONDS,
                self::MAX_BYTES,
                $validated->resolveMap(),
            );

            return $this->handleResponse($uri, $response, $config, $unlisted, $cached);
        } catch (UcpProtocolException $failure) {
            return $this->handleFailure($uri, $failure, $config, $unlisted, $cached);
        }
    }

    private function handleResponse(string $uri, DiscoveryHttpResponse $response, RuntimeConfig $config, bool $unlisted, ?CachedDocument $cached): string
    {
        if ($response->statusCode === 304 && $cached !== null) {
            $this->store($uri, $cached->payload, $response, $config, $cached->etag);
            $this->clearFailures($unlisted, $uri, $config->tenantId);
            $this->decode($cached->payload);

            return $cached->payload;
        }

        if ($response->statusCode !== 200) {
            throw new UcpProtocolException(ProtocolErrorCode::ProfileUnreachable, sprintf('The profile server answered with HTTP %d.', $response->statusCode));
        }

        $this->decode($response->body);
        $this->store($uri, $response->body, $response, $config, null);
        $this->clearFailures($unlisted, $uri, $config->tenantId);

        return $response->body;
    }

    private function handleFailure(string $uri, UcpProtocolException $failure, RuntimeConfig $config, bool $unlisted, ?CachedDocument $cached): string
    {
        if ($unlisted) {
            $this->recordFailure($uri, $config->discovery, $config->tenantId, $this->clock->now()->getTimestamp());
        }

        if ($cached !== null && $failure->errorCode === ProtocolErrorCode::ProfileUnreachable) {
            $this->decode($cached->payload);

            return $cached->payload;
        }

        throw $failure;
    }

    /**
     * @param list<string> $allowed
     */
    private function listed(string $host, array $allowed): bool
    {
        foreach ($allowed as $entry) {
            $entry = strtolower($entry);

            if ($host === $entry || str_ends_with($host, '.' . $entry)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Seconds the caller must wait, or null when this fetch may go ahead. A fetch that goes
     * ahead is counted against the window.
     */
    private function budgetDelay(string $uri, DiscoveryConfig $discovery, ?string $tenant, int $now): ?int
    {
        $backoffUntil = $this->budget->retryAfter($uri, $tenant);

        if ($backoffUntil !== null && $backoffUntil > $now) {
            return $backoffUntil - $now;
        }

        $window = $discovery->budget->windowSeconds;
        $windowStart = $now - ($now % $window);

        if ($this->budget->countFetch($windowStart, $tenant) > $discovery->budget->maxFetchesPerWindow) {
            return max(1, $windowStart + $window - $now);
        }

        return null;
    }

    private function recordFailure(string $uri, DiscoveryConfig $discovery, ?string $tenant, int $now): void
    {
        $budget = $discovery->budget;
        $failures = $this->budget->recordFailure($uri, $now + $budget->backoffBaseSeconds, $tenant);
        $delay = min($budget->backoffMaxSeconds, $budget->backoffBaseSeconds * (2 ** min($failures - 1, 30)));

        $this->budget->extendBackoff($uri, $now + $delay, $tenant);
    }

    private function clearFailures(bool $unlisted, string $uri, ?string $tenant): void
    {
        if ($unlisted) {
            $this->budget->clearFailures($uri, $tenant);
        }
    }

    private function store(string $uri, string $payload, DiscoveryHttpResponse $response, RuntimeConfig $config, ?string $previousEtag): void
    {
        $etag = $response->header('etag') ?? $previousEtag;
        $expiresAt = $this->clock->now()->getTimestamp() + $this->freshness($response->header('cache-control'), $config->discovery);

        $this->cache->save(new CachedDocument($uri, $payload, $expiresAt, $etag === '' ? null : $etag), $config->tenantId);
    }

    /**
     * `max-age` (or `s-maxage`) clamped between the 60 second floor and the configured ceiling;
     * `no-store` and `no-cache` get the floor; without a directive the ceiling applies.
     */
    private function freshness(?string $cacheControl, DiscoveryConfig $discovery): int
    {
        $floor = DiscoveryConfig::MIN_PROFILE_CACHE_MAX_AGE;
        $ceiling = max($floor, $discovery->platformProfileCacheTtl);
        $directives = strtolower($cacheControl ?? '');

        foreach (['s-maxage', 'max-age'] as $directive) {
            if (preg_match('/(?:^|[\s,])' . $directive . '\s*=\s*"?(\d+)"?/', $directives, $matches) === 1) {
                return max($floor, min($ceiling, (int) $matches[1]));
            }
        }

        if (preg_match('/(?:^|[\s,])(?:no-store|no-cache)(?:$|[\s,])/', $directives) === 1) {
            return $floor;
        }

        return $ceiling;
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(string $body): array
    {
        try {
            $document = json_decode($body, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new UcpProtocolException(ProtocolErrorCode::ProfileMalformed, 'The profile is not valid JSON.');
        }

        if (! is_array($document) || ($document !== [] && array_is_list($document))) {
            throw new UcpProtocolException(ProtocolErrorCode::ProfileMalformed, 'The profile is not a JSON object.');
        }

        return ProfileDocumentCodec::stringKeys($document);
    }
}
