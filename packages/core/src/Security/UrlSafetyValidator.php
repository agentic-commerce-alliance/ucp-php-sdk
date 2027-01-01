<?php

declare(strict_types=1);

namespace Ucp\Sdk\Security;

use Ucp\Sdk\Config\SecurityConfig;
use Ucp\Sdk\Enum\PlatformPolicy;
use Ucp\Sdk\Security\Exception\InvalidProfileUrlException;
use Ucp\Sdk\Security\Exception\UnsafeUrlException;

/**
 * Decides whether the SDK may fetch a profile or key URL a peer handed it (SSRF defence).
 *
 * A URL is refused when it is not an absolute https URL (plain http only for loopback in
 * development mode), carries userinfo, names a metadata host, uses a port other than 443 or
 * 8443, resolves to any special-use address (see {@see SpecialUseAddress}), or falls outside
 * the allow list. Under {@see PlatformPolicy::All} the allow list is waived, the address checks
 * are not.
 */
final class UrlSafetyValidator
{
    private const REMOTE_ALLOWED_PORTS = [443, 8443];

    private const BLOCKED_HOSTS = [
        '169.254.169.254',
        'metadata.google.internal',
        'metadata',
    ];

    /**
     * @param \Closure(string): list<string>|null $dnsResolver replaces real DNS, for tests
     */
    public function __construct(
        private readonly SecurityConfig $config,
        private readonly bool $developmentMode = false,
        private readonly ?\Closure $dnsResolver = null,
    ) {
    }

    /**
     * @param list<string>|null $allowedHosts replaces `SecurityConfig::$allowedProfileHosts`,
     *                                        for example with the agent domain list
     *
     * @throws InvalidProfileUrlException when the value is not a usable URL
     * @throws UnsafeUrlException         when the URL points somewhere it must not be fetched from
     */
    public function validate(string $uri, ?array $allowedHosts = null, ?PlatformPolicy $policy = null): ValidatedProfileUri
    {
        [$scheme, $host, $port] = $this->parse($uri);

        if (in_array($host, self::BLOCKED_HOSTS, true)) {
            throw new UnsafeUrlException(sprintf('Profile host "%s" is blocked.', $host));
        }

        $local = $this->isLocalHost($host);
        $this->assertSchemeAndPortAllowed($scheme, $port, $local);

        [$resolvedIp, $usesDns] = $this->assertResolvesPublic($host);

        if (($policy ?? $this->config->platformPolicy) === PlatformPolicy::All) {
            // Loopback skips the port and address rules for local development. Without that
            // mode, "any public host" must not become "and this server's own services".
            if ($local && ! $this->developmentMode) {
                throw new UnsafeUrlException(sprintf('Profile host "%s" is not allowed.', $host));
            }
        } else {
            $this->assertHostAllowed($host, $allowedHosts ?? $this->config->allowedProfileHosts);
        }

        return new ValidatedProfileUri($uri, $host, $port, $resolvedIp, $usesDns);
    }

    /**
     * @return array{string, string, int} scheme, host and port
     */
    private function parse(string $uri): array
    {
        $parts = parse_url($uri);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));
        $port = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));

        if ($scheme !== 'https' && $scheme !== 'http') {
            throw new InvalidProfileUrlException('Profile URI must use http or https.');
        }

        if ($host === '') {
            throw new InvalidProfileUrlException('Profile URI must contain a host.');
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new InvalidProfileUrlException('Profile URI must not include userinfo.');
        }

        return [$scheme, $host, $port];
    }

    private function assertSchemeAndPortAllowed(string $scheme, int $port, bool $local): void
    {
        if ($scheme === 'http' && (! $local || ! $this->developmentMode)) {
            throw new UnsafeUrlException('Plain http is only allowed for local hosts in development mode.');
        }

        if (! $local && ! in_array($port, self::REMOTE_ALLOWED_PORTS, true)) {
            throw new UnsafeUrlException(sprintf('Profile port "%d" is not allowed.', $port));
        }
    }

    /**
     * @param list<string> $allowedHosts
     */
    private function assertHostAllowed(string $host, array $allowedHosts): void
    {
        if ($allowedHosts === [] && $this->developmentMode && $this->isLocalHost($host)) {
            return;
        }

        foreach ($allowedHosts as $allowedHost) {
            $allowedHost = strtolower($allowedHost);
            if ($host === $allowedHost || str_ends_with($host, '.' . $allowedHost)) {
                return;
            }
        }

        throw new UnsafeUrlException(sprintf('Profile host "%s" is not allowed.', $host));
    }

    private function isLocalHost(string $host): bool
    {
        return in_array($host, ['localhost', '127.0.0.1', '::1'], true);
    }

    /**
     * @return array{?string, bool} the pinned address and whether DNS was involved
     */
    private function assertResolvesPublic(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            if (! $this->isLocalHost($host) && SpecialUseAddress::isSpecialUse($host)) {
                throw new UnsafeUrlException(sprintf('Profile host "%s" is a blocked IP address.', $host));
            }

            return [null, false];
        }

        $addresses = $this->resolveHost($host);
        if ($addresses === []) {
            throw new UnsafeUrlException(sprintf('Profile host "%s" did not resolve to any IP address.', $host));
        }

        $local = $this->isLocalHost($host);
        foreach ($addresses as $address) {
            if ($local && $this->isLocalHost($address)) {
                continue;
            }

            if (SpecialUseAddress::isSpecialUse($address)) {
                throw new UnsafeUrlException(sprintf('Profile host "%s" resolves to a blocked IP address.', $host));
            }
        }

        return [$addresses[0], true];
    }

    /**
     * @return list<string>
     */
    private function resolveHost(string $host): array
    {
        if ($this->dnsResolver !== null) {
            return array_values(array_unique(array_filter(
                ($this->dnsResolver)($host),
                static fn (string $address): bool => $address !== '',
            )));
        }

        $addresses = [];
        $records = @dns_get_record($host, DNS_A | DNS_AAAA);
        foreach (is_array($records) ? $records : [] as $record) {
            $address = $record['ip'] ?? $record['ipv6'] ?? null;
            if (is_string($address) && $address !== '') {
                $addresses[] = $address;
            }
        }

        if ($addresses === []) {
            $addresses = gethostbynamel($host) ?: [];
        }

        return array_values(array_unique($addresses));
    }
}
