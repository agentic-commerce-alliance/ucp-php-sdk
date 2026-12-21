<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\DependencyInjection;

use Ucp\Sdk\Config\DiscoveryBudget;
use Ucp\Sdk\Config\DiscoveryConfig;
use Ucp\Sdk\Config\IdempotencyConfig;
use Ucp\Sdk\Config\OAuthConfig;
use Ucp\Sdk\Config\ProtocolConfig;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Config\SecurityConfig;
use Ucp\Sdk\Config\SigningKeyConfig;
use Ucp\Sdk\Config\TransportConfig;
use Ucp\Sdk\Config\WebhookConfig;
use Ucp\Sdk\Enum\PlatformPolicy;
use Ucp\Sdk\Enum\SignatureAlgorithm;
use Ucp\Sdk\Enum\SignaturePolicy;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpProtocolVersion;

/**
 * Instantiates a validated {@see RuntimeConfig} from normalized Symfony bundle configuration.
 *
 * @internal
 */
final class RuntimeConfigFactory
{
    /**
     * @param array<string, mixed> $config
     */
    public static function create(array $config): RuntimeConfig
    {
        $tenantId = is_string($config['tenant_id'] ?? null) && trim($config['tenant_id']) !== '' ? trim($config['tenant_id']) : null;

        return new RuntimeConfig(
            self::buildProtocolConfig(self::section($config, 'protocol')),
            self::buildSecurityConfig(self::section($config, 'security')),
            self::buildTransportConfig(self::section($config, 'transport')),
            self::buildDiscoveryConfig(self::section($config, 'discovery')),
            self::buildIdempotencyConfig(self::section($config, 'idempotency')),
            self::buildWebhookConfig(self::section($config, 'webhooks')),
            self::buildSigningKeyConfig(self::section($config, 'signing_keys')),
            self::buildOAuthConfig(self::section($config, 'oauth')),
            $tenantId,
        );
    }

    /**
     * @param array<string, mixed> $protocol
     */
    private static function buildProtocolConfig(array $protocol): ProtocolConfig
    {
        $baseUri = self::string($protocol, 'base_uri', '');
        $effectiveBaseUri = $baseUri !== '' ? $baseUri : 'https://localhost';
        $primaryVersion = UcpProtocolVersion::from(self::string($protocol, 'primary_version', UcpProtocolVersion::current()->value));
        $enabledVersionStrings = self::stringList($protocol, 'enabled_versions');
        $enabledVersions = $enabledVersionStrings === []
            ? [$primaryVersion]
            : array_map(static fn (string $value): UcpProtocolVersion => UcpProtocolVersion::from($value), $enabledVersionStrings);

        return new ProtocolConfig(
            $effectiveBaseUri,
            $primaryVersion,
            $enabledVersions,
            self::stringList($protocol, 'enabled_capabilities'),
            self::stringMap($protocol, 'external_supported_versions'),
            self::bool($protocol, 'fulfillment_on_catalog', false),
        );
    }

    /**
     * @param array<string, mixed> $security
     */
    private static function buildSecurityConfig(array $security): SecurityConfig
    {
        return new SecurityConfig(
            SignaturePolicy::from(self::string($security, 'signature_policy', SignaturePolicy::Log->value)),
            self::bool($security, 'response_signing_enabled', false),
            self::int($security, 'signature_max_lifetime_seconds', 300),
            PlatformPolicy::from(self::string($security, 'platform_policy', PlatformPolicy::Listed->value)),
            self::stringList($security, 'allowed_profile_hosts'),
            self::stringList($security, 'allowed_agent_domains'),
            self::int($security, 'max_request_body_bytes', 262144),
            self::bool($security, 'ap2_enabled', false),
        );
    }

    /**
     * @param array<string, mixed> $transport
     */
    private static function buildTransportConfig(array $transport): TransportConfig
    {
        $transports = array_map(
            static fn (string $value): Transport => Transport::from($value),
            self::stringList($transport, 'enabled', [Transport::Rest->value]),
        );

        return new TransportConfig(
            $transports,
            self::stringMap($transport, 'endpoints'),
            self::stringList($transport, 'allowed_embedded_origins'),
            self::versionEndpoints($transport),
            self::stringList($transport, 'embedded_frame_ancestors'),
            self::stringList($transport, 'embedded_delegations'),
        );
    }

    /**
     * @param array<string, mixed> $transport
     *
     * @return array<string, array<string, string>>
     */
    private static function versionEndpoints(array $transport): array
    {
        if (! is_array($transport['version_endpoints'] ?? null)) {
            return [];
        }

        $result = [];

        foreach ($transport['version_endpoints'] as $version => $endpoints) {
            if (is_array($endpoints)) {
                $result[(string) $version] = self::stringMap(['endpoints' => $endpoints], 'endpoints');
            }
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $discovery
     */
    private static function buildDiscoveryConfig(array $discovery): DiscoveryConfig
    {
        $budget = self::section($discovery, 'budget');

        return new DiscoveryConfig(
            self::int($discovery, 'profile_cache_max_age', 300),
            self::int($discovery, 'platform_profile_cache_ttl', 600),
            self::int($discovery, 'platform_profile_cache_max_entries', 1000),
            new DiscoveryBudget(
                self::int($budget, 'max_fetches_per_window', 60),
                self::int($budget, 'window_seconds', 60),
                self::int($budget, 'backoff_base_seconds', 30),
                self::int($budget, 'backoff_max_seconds', 3600),
            ),
            self::bool($discovery, 'development_mode', false),
        );
    }

    /**
     * @param array<string, mixed> $idempotency
     */
    private static function buildIdempotencyConfig(array $idempotency): IdempotencyConfig
    {
        return new IdempotencyConfig(
            self::bool($idempotency, 'required', false),
            self::int($idempotency, 'ttl_seconds', 86400),
            self::int($idempotency, 'max_stored_response_bytes', 262144),
        );
    }

    /**
     * @param array<string, mixed> $webhooks
     */
    private static function buildWebhookConfig(array $webhooks): WebhookConfig
    {
        return new WebhookConfig(
            self::int($webhooks, 'timeout_seconds', 10),
            self::int($webhooks, 'max_response_body_bytes', 262144),
            self::int($webhooks, 'max_retries', 3),
        );
    }

    /**
     * @param array<string, mixed> $signingKeys
     */
    private static function buildSigningKeyConfig(array $signingKeys): SigningKeyConfig
    {
        return new SigningKeyConfig(
            self::string($signingKeys, 'default_kid', 'default'),
            SignatureAlgorithm::from(self::string($signingKeys, 'algorithm', SignatureAlgorithm::Es256->value)),
            self::string($signingKeys, 'retire_after', 'P30D'),
            self::string($signingKeys, 'retired_retention', 'P30D'),
        );
    }

    /**
     * @param array<string, mixed> $oauth
     */
    private static function buildOAuthConfig(array $oauth): OAuthConfig
    {
        $issuer = is_string($oauth['issuer'] ?? null) && trim($oauth['issuer']) !== '' ? trim($oauth['issuer']) : null;

        return new OAuthConfig(
            self::int($oauth, 'authorization_code_ttl_seconds', 600),
            $issuer,
        );
    }

    /**
     * @param array<string, mixed> $source
     *
     * @return array<string, mixed>
     */
    private static function section(array $source, string $key): array
    {
        /** @var array<string, mixed> $value */
        $value = is_array($source[$key] ?? null) ? $source[$key] : [];

        return $value;
    }

    /**
     * @param array<string, mixed> $source
     */
    private static function string(array $source, string $key, string $default): string
    {
        return is_string($source[$key] ?? null) ? $source[$key] : $default;
    }

    /**
     * @param array<string, mixed> $source
     */
    private static function int(array $source, string $key, int $default): int
    {
        return is_int($source[$key] ?? null) ? $source[$key] : $default;
    }

    /**
     * @param array<string, mixed> $source
     */
    private static function bool(array $source, string $key, bool $default): bool
    {
        return is_bool($source[$key] ?? null) ? $source[$key] : $default;
    }

    /**
     * @param array<string, mixed> $source
     * @param list<string>         $default
     *
     * @return list<string>
     */
    private static function stringList(array $source, string $key, array $default = []): array
    {
        if (! is_array($source[$key] ?? null)) {
            return $default;
        }

        return array_values(array_filter($source[$key], 'is_string'));
    }

    /**
     * @param array<string, mixed> $source
     *
     * @return array<string, string>
     */
    private static function stringMap(array $source, string $key): array
    {
        if (! is_array($source[$key] ?? null)) {
            return [];
        }

        $result = [];

        foreach ($source[$key] as $k => $v) {
            if (is_string($v)) {
                $result[(string) $k] = $v;
            }
        }

        return $result;
    }
}
