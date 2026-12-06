<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Profile;

use Ucp\Sdk\Domain\Security\AgentKeyDirectory;
use Ucp\Sdk\Enum\UcpCapability;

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

    /**
     * Where the business sends order events: the `webhook_url` in the `config` of the platform's
     * `dev.ucp.shopping.order` capability (`shopping/order/index.md`, "Webhook URL Configuration"),
     * taken from the first entry that carries a non-empty string. `null` when the platform declares
     * none. The URL is returned as published; the webhook deliverer validates it against the
     * security configuration before it sends anything.
     */
    public function orderWebhookUrl(): ?string
    {
        foreach ($this->capabilities[UcpCapability::Order->value] ?? [] as $entry) {
            $url = $entry->config?->members['webhook_url'] ?? null;

            if (is_string($url) && trim($url) !== '') {
                return $url;
            }
        }

        return null;
    }
}
