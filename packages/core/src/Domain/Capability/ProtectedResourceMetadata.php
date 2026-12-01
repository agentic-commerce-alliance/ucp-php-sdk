<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Capability;

/**
 * The RFC 9728 protected-resource metadata document served at
 * `/.well-known/oauth-protected-resource`, pointing a client at the authorization server that
 * issues tokens for the UCP API.
 */
final class ProtectedResourceMetadata
{
    /**
     * @param list<string> $authorizationServers issuer identifiers
     * @param list<string> $scopesSupported
     */
    public function __construct(
        public readonly string $resource,
        public readonly array $authorizationServers,
        public readonly array $scopesSupported = [],
    ) {
        if (preg_match('#^https://[^/?\#\s]+(?:/[^?\#\s]*)?$#', $resource) !== 1) {
            throw new \InvalidArgumentException('The resource identifier must be an https URL without query or fragment (RFC 9728 section 2).');
        }

        if ($authorizationServers === []) {
            throw new \InvalidArgumentException('A protected resource must name at least one authorization server.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function toWire(): array
    {
        $wire = [
            'resource' => $this->resource,
            'authorization_servers' => $this->authorizationServers,
            'bearer_methods_supported' => ['header'],
        ];

        if ($this->scopesSupported !== []) {
            $wire['scopes_supported'] = $this->scopesSupported;
        }

        return $wire;
    }
}
