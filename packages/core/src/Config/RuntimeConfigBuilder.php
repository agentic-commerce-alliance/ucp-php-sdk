<?php

declare(strict_types=1);

namespace Ucp\Sdk\Config;

/**
 * Builds a RuntimeConfig from safe defaults, one group at a time.
 *
 * Every `with*` method returns a new builder, so a base builder can be shared and specialised
 * per tenant without one caller's choices leaking into another's.
 */
final class RuntimeConfigBuilder
{
    private function __construct(
        private readonly ProtocolConfig $protocol,
        private readonly SecurityConfig $security,
        private readonly TransportConfig $transport,
        private readonly DiscoveryConfig $discovery,
        private readonly IdempotencyConfig $idempotency,
        private readonly WebhookConfig $webhooks,
        private readonly SigningKeyConfig $signingKeys,
        private readonly OAuthConfig $oauth,
        private readonly ?string $tenantId,
    ) {
    }

    public static function create(string $baseUri): self
    {
        return new self(
            new ProtocolConfig($baseUri),
            new SecurityConfig(),
            new TransportConfig(),
            new DiscoveryConfig(),
            new IdempotencyConfig(),
            new WebhookConfig(),
            new SigningKeyConfig(),
            new OAuthConfig(),
            null,
        );
    }

    /**
     * Starts from every group of an existing config, so a per-request resolver can override the
     * parts it owns and keep the rest of the host's configuration.
     */
    public static function from(RuntimeConfig $config): self
    {
        return new self(
            $config->protocol,
            $config->security,
            $config->transport,
            $config->discovery,
            $config->idempotency,
            $config->webhooks,
            $config->signingKeys,
            $config->oauth,
            $config->tenantId,
        );
    }

    public function withProtocol(ProtocolConfig $protocol): self
    {
        return new self($protocol, $this->security, $this->transport, $this->discovery, $this->idempotency, $this->webhooks, $this->signingKeys, $this->oauth, $this->tenantId);
    }

    public function withSecurity(SecurityConfig $security): self
    {
        return new self($this->protocol, $security, $this->transport, $this->discovery, $this->idempotency, $this->webhooks, $this->signingKeys, $this->oauth, $this->tenantId);
    }

    public function withTransport(TransportConfig $transport): self
    {
        return new self($this->protocol, $this->security, $transport, $this->discovery, $this->idempotency, $this->webhooks, $this->signingKeys, $this->oauth, $this->tenantId);
    }

    public function withDiscovery(DiscoveryConfig $discovery): self
    {
        return new self($this->protocol, $this->security, $this->transport, $discovery, $this->idempotency, $this->webhooks, $this->signingKeys, $this->oauth, $this->tenantId);
    }

    public function withIdempotency(IdempotencyConfig $idempotency): self
    {
        return new self($this->protocol, $this->security, $this->transport, $this->discovery, $idempotency, $this->webhooks, $this->signingKeys, $this->oauth, $this->tenantId);
    }

    public function withWebhooks(WebhookConfig $webhooks): self
    {
        return new self($this->protocol, $this->security, $this->transport, $this->discovery, $this->idempotency, $webhooks, $this->signingKeys, $this->oauth, $this->tenantId);
    }

    public function withSigningKeys(SigningKeyConfig $signingKeys): self
    {
        return new self($this->protocol, $this->security, $this->transport, $this->discovery, $this->idempotency, $this->webhooks, $signingKeys, $this->oauth, $this->tenantId);
    }

    public function withOAuth(OAuthConfig $oauth): self
    {
        return new self($this->protocol, $this->security, $this->transport, $this->discovery, $this->idempotency, $this->webhooks, $this->signingKeys, $oauth, $this->tenantId);
    }

    public function withTenantId(?string $tenantId): self
    {
        return new self($this->protocol, $this->security, $this->transport, $this->discovery, $this->idempotency, $this->webhooks, $this->signingKeys, $this->oauth, $tenantId);
    }

    public function build(): RuntimeConfig
    {
        return new RuntimeConfig(
            $this->protocol,
            $this->security,
            $this->transport,
            $this->discovery,
            $this->idempotency,
            $this->webhooks,
            $this->signingKeys,
            $this->oauth,
            $this->tenantId,
        );
    }
}
