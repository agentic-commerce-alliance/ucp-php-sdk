<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Profile;

use Ucp\Sdk\Domain\Security\AgentKeyDirectory;

/**
 * The profile a calling platform advertises in its `UCP-Agent` header, fetched and decoded.
 */
final class PlatformProfile
{
    /**
     * @param array<string, list<ProfileEntity>> $services
     * @param array<string, list<ProfileEntity>> $capabilities
     * @param array<string, list<ProfileEntity>> $paymentHandlers
     */
    public function __construct(
        public readonly string $uri,
        public readonly string $version,
        public readonly array $services = [],
        public readonly array $capabilities = [],
        public readonly array $paymentHandlers = [],
        public readonly AgentKeyDirectory $keys = new AgentKeyDirectory(''),
    ) {
    }

    /**
     * The stable identity this platform is scoped by in storage: a hash of the profile URI, so a
     * stored record never carries the URI itself and two platforms can never share a scope.
     */
    public function scopeHash(): string
    {
        return hash('sha256', $this->uri);
    }
}
