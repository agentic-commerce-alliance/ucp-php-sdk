<?php

declare(strict_types=1);

namespace Ucp\Sdk\Config;

/**
 * Everything the runtime needs to know about one business, grouped by concern.
 *
 * `$tenantId` scopes stored state when one installation serves several businesses; null is the
 * single-tenant default.
 */
final class RuntimeConfig
{
    public function __construct(
        public readonly ProtocolConfig $protocol,
        public readonly SecurityConfig $security,
        public readonly TransportConfig $transport,
        public readonly DiscoveryConfig $discovery = new DiscoveryConfig(),
        public readonly IdempotencyConfig $idempotency = new IdempotencyConfig(),
        public readonly WebhookConfig $webhooks = new WebhookConfig(),
        public readonly SigningKeyConfig $signingKeys = new SigningKeyConfig(),
        public readonly OAuthConfig $oauth = new OAuthConfig(),
        public readonly ?string $tenantId = null,
    ) {
        if ($tenantId !== null && trim($tenantId) === '') {
            throw new \InvalidArgumentException('RuntimeConfig::$tenantId must be null or a non-empty string.');
        }
    }

    public static function builder(string $baseUri): RuntimeConfigBuilder
    {
        return RuntimeConfigBuilder::create($baseUri);
    }

    /**
     * A builder seeded with this config's groups and tenant id. Use it to derive a per-tenant
     * config from the host's configured one instead of starting over from the defaults.
     */
    public function toBuilder(): RuntimeConfigBuilder
    {
        return RuntimeConfigBuilder::from($this);
    }
}
