<?php

declare(strict_types=1);

namespace Ucp\Sdk\Internal\Webhook;

use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Domain\Security\ManagedSigningKey;
use Ucp\Sdk\Domain\Webhook\WebhookDispatchResult;
use Ucp\Sdk\Enum\SignatureAlgorithm;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Internal\Uuid7;
use Ucp\Sdk\Repository\ManagedSigningKeyRepositoryInterface;
use Ucp\Sdk\Repository\Record\SigningKeyRecord;
use Ucp\Sdk\Repository\Record\SigningKeyStatus;
use Ucp\Sdk\Security\Rfc9421RequestSigner;
use Ucp\Sdk\Security\UrlSafetyValidator;
use Ucp\Sdk\Service\ClockInterface;
use Ucp\Sdk\Service\SystemClock;
use Ucp\Sdk\Service\WebhookTransportInterface;

/**
 * Checks the target, signs the body and delivers it, retrying transient failures.
 *
 * Every attempt of one delivery carries the same `Webhook-Id` and `Webhook-Timestamp`, so a receiver
 * deduplicating on the id sees one event. Each attempt is signed afresh, because `created` is the
 * moment of signing and a verifier rejects a stale one.
 */
final class WebhookDeliverer
{
    private const RETRY_AFTER_CAP_SECONDS = 10;

    /**
     * @param \Closure(int): void|null                $sleeper     waits the given number of seconds; `sleep()` by default
     * @param \Closure(string): list<string>|null     $dnsResolver replaces real DNS in the SSRF check, for tests
     */
    public function __construct(
        private readonly WebhookTransportInterface $transport,
        private readonly ManagedSigningKeyRepositoryInterface $keys,
        private readonly ClockInterface $clock = new SystemClock(),
        private readonly ?\Closure $sleeper = null,
        private readonly ?\Closure $dnsResolver = null,
    ) {
    }

    /**
     * @throws \Ucp\Sdk\Security\Exception\SecurityException when the target is not a safe place to POST to
     * @throws UcpProtocolException                          when no active signing key exists, or `$webhookId` is not a UUID
     */
    public function deliver(string $targetUrl, string $body, ?string $webhookId, RuntimeConfig $config, ?\DateTimeImmutable $occurredAt = null): WebhookDispatchResult
    {
        $target = (new UrlSafetyValidator($config->security, $config->discovery->developmentMode, $this->dnsResolver))
            ->validate($targetUrl, $config->security->allowedAgentDomains, $config->security->platformPolicy);

        $key = $this->signingKey($config);
        $now = $this->clock->now();
        $webhookId ??= Uuid7::generate($now);

        if (! Uuid7::isValid($webhookId)) {
            throw new UcpProtocolException(ProtocolErrorCode::InternalError, 'A Webhook-Id must be a UUID.');
        }

        $headers = [
            'Content-Type' => 'application/json',
            'UCP-Agent' => sprintf('profile="%s/.well-known/ucp"', rtrim($config->protocol->baseUri, '/')),
            'Webhook-Id' => $webhookId,
            'Webhook-Timestamp' => (string) ($occurredAt ?? $now)->getTimestamp(),
        ];
        $signer = new Rfc9421RequestSigner($this->clock);
        $components = $this->components($targetUrl);
        $attempts = 0;
        $status = null;
        $failure = '';
        $retryAfter = null;

        do {
            if ($attempts > 0) {
                $this->wait($attempts, $retryAfter);
            }

            ++$attempts;
            $signed = $headers + $this->title($signer->sign(new HttpRequest('POST', $targetUrl, $headers, [], $body), $key, $components));

            try {
                $response = $this->transport->post($target, $signed, $body, $config->webhooks);
            } catch (\Throwable $error) {
                $status = null;
                $failure = $error->getMessage();
                $retryAfter = null;

                continue;
            }

            $status = $response->statusCode;
            $retryAfter = $this->retryAfter($response->headers);

            if ($status >= 200 && $status < 300) {
                return new WebhookDispatchResult($webhookId, $targetUrl, true, $attempts, $status);
            }

            $failure = sprintf('The receiver answered HTTP %d.', $status);

            if (! $this->retryable($status)) {
                break;
            }
        } while ($attempts <= $config->webhooks->maxRetries);

        return new WebhookDispatchResult($webhookId, $targetUrl, false, $attempts, $status, $failure);
    }

    private function signingKey(RuntimeConfig $config): ManagedSigningKey
    {
        $active = array_values(array_filter(
            $this->keys->active($config->tenantId),
            static fn (SigningKeyRecord $record): bool => $record->status === SigningKeyStatus::Active,
        ));

        if ($active === []) {
            throw new UcpProtocolException(ProtocolErrorCode::InternalError, 'No active signing key is stored, so the webhook cannot be signed.');
        }

        $record = $active[0];

        foreach ($active as $candidate) {
            if ($candidate->kid === $config->signingKeys->defaultKid) {
                $record = $candidate;
            }
        }

        $algorithm = SignatureAlgorithm::tryFrom($record->algorithm)
            ?? throw new UcpProtocolException(ProtocolErrorCode::InternalError, sprintf('Signing key "%s" uses an unsupported algorithm.', $record->kid));

        return new ManagedSigningKey($record->kid, $algorithm, $record->publicKeyPem, $record->privateKeyPem);
    }

    /**
     * The spec's REST request components, plus the two Standard Webhooks headers so a captured
     * signature cannot be replayed under another id or time.
     *
     * @return list<string>
     */
    private function components(string $targetUrl): array
    {
        $components = ['"@method"', '"@authority"', '"@path"'];

        if (parse_url($targetUrl, PHP_URL_QUERY) !== null) {
            $components[] = '"@query"';
        }

        return [...$components, '"ucp-agent"', '"content-digest"', '"content-type"', '"webhook-id"', '"webhook-timestamp"'];
    }

    /**
     * @param array<string, string> $headers lowercase-keyed signer output
     *
     * @return array<string, string>
     */
    private function title(array $headers): array
    {
        $titled = [];

        foreach ($headers as $name => $value) {
            $titled[implode('-', array_map('ucfirst', explode('-', $name)))] = $value;
        }

        return $titled;
    }

    private function retryable(int $status): bool
    {
        return $status === 408 || $status === 425 || $status === 429 || $status >= 500;
    }

    /**
     * @param array<string, string> $headers
     */
    private function retryAfter(array $headers): ?int
    {
        $value = array_change_key_case($headers, CASE_LOWER)['retry-after'] ?? null;

        return $value !== null && preg_match('/^\d{1,6}$/', $value) === 1 ? (int) $value : null;
    }

    private function wait(int $attempts, ?int $retryAfter): void
    {
        $seconds = min($retryAfter ?? 1 << ($attempts - 1), self::RETRY_AFTER_CAP_SECONDS);

        if ($this->sleeper !== null) {
            ($this->sleeper)($seconds);

            return;
        }

        sleep($seconds);
    }
}
