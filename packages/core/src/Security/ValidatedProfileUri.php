<?php

declare(strict_types=1);

namespace Ucp\Sdk\Security;

/**
 * A URL that passed the SSRF checks, with the address it resolved to.
 *
 * A fetcher must connect to {@see self::$resolvedIp} (see {@see self::resolveMap()}) rather
 * than resolve the name a second time, or a DNS answer that changes between the check and the
 * connection defeats the check.
 */
final readonly class ValidatedProfileUri
{
    public function __construct(
        public string $uri,
        public string $host,
        public int $port,
        public ?string $resolvedIp = null,
        public bool $usesDnsResolution = false,
    ) {
    }

    /**
     * @return array<string, string> host to pinned IP, empty when the host is already an IP
     */
    public function resolveMap(): array
    {
        if (! $this->usesDnsResolution || $this->resolvedIp === null || $this->resolvedIp === '') {
            return [];
        }

        return [$this->host => $this->resolvedIp];
    }
}
