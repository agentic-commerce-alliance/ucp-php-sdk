<?php

declare(strict_types=1);

namespace Ucp\Sdk\Config;

/**
 * Everything the runtime needs to know about one business, grouped by concern.
 *
 * `$tenantId` scopes stored state when one installation serves several businesses; null is the
 * single-tenant default.
 */
final readonly class RuntimeConfig
{
    public function __construct(
        public ProtocolConfig $protocol,
        public SecurityConfig $security,
        public TransportConfig $transport,
        public DiscoveryConfig $discovery = new DiscoveryConfig(),
        public IdempotencyConfig $idempotency = new IdempotencyConfig(),
        public WebhookConfig $webhooks = new WebhookConfig(),
        public SigningKeyConfig $signingKeys = new SigningKeyConfig(),
        public OAuthConfig $oauth = new OAuthConfig(),
        public ?string $tenantId = null,
    ) {
        if ($tenantId !== null && trim($tenantId) === '') {
            throw new \InvalidArgumentException('RuntimeConfig::$tenantId must be null or a non-empty string.');
        }
    }

    public static function builder(string $baseUri): RuntimeConfigBuilder
    {
        return RuntimeConfigBuilder::create($baseUri);
    }
}
