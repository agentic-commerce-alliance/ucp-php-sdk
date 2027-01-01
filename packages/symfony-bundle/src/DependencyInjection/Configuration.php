<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\DependencyInjection;

use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;
use Ucp\Sdk\Enum\PlatformPolicy;
use Ucp\Sdk\Enum\SignatureAlgorithm;
use Ucp\Sdk\Enum\SignaturePolicy;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpProtocolVersion;

/**
 * Nested Symfony bundle configuration mirroring {@see \Ucp\Sdk\Config\RuntimeConfig} 1:1 (#192).
 */
final class Configuration implements ConfigurationInterface
{
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder('ucp_sdk');
        $root = $treeBuilder->getRootNode();

        $root
            ->children()
                ->scalarNode('tenant_id')->defaultNull()->end()
            ->end();

        $this->addProtocolSection($root);
        $this->addSecuritySection($root);
        $this->addTransportSection($root);
        $this->addDiscoverySection($root);
        $this->addIdempotencyAndWebhooksSection($root);
        $this->addSigningKeysAndOAuthSection($root);
        $this->addStorageAndAgentCardSection($root);

        return $treeBuilder;
    }

    private function addProtocolSection(ArrayNodeDefinition $root): void
    {
        $root->children()
            ->arrayNode('protocol')
                ->addDefaultsIfNotSet()
                ->children()
                    ->scalarNode('base_uri')->defaultValue('')->end()
                    ->enumNode('primary_version')
                        ->values(array_map(static fn (UcpProtocolVersion $v): string => $v->value, UcpProtocolVersion::servableVersions()))
                        ->defaultValue(UcpProtocolVersion::current()->value)
                    ->end()
                    ->arrayNode('enabled_versions')
                        ->scalarPrototype()->end()
                        ->defaultValue([])
                    ->end()
                    ->arrayNode('enabled_capabilities')
                        ->scalarPrototype()->end()
                        ->defaultValue([])
                    ->end()
                    ->arrayNode('external_supported_versions')
                        ->useAttributeAsKey('version')
                        // Versions are dates; Symfony would otherwise turn "2025-12-01" into "2025_12_01".
                        ->normalizeKeys(false)
                        ->scalarPrototype()->end()
                        ->defaultValue([])
                    ->end()
                    ->booleanNode('fulfillment_on_catalog')->defaultFalse()->end()
                ->end()
            ->end()
        ->end();
    }

    private function addSecuritySection(ArrayNodeDefinition $root): void
    {
        $root->children()
            ->arrayNode('security')
                ->addDefaultsIfNotSet()
                ->children()
                    ->enumNode('signature_policy')
                        ->values(array_map(static fn (SignaturePolicy $p): string => $p->value, SignaturePolicy::cases()))
                        ->defaultValue(SignaturePolicy::Log->value)
                    ->end()
                    ->booleanNode('response_signing_enabled')->defaultFalse()->end()
                    ->integerNode('signature_max_lifetime_seconds')->min(1)->defaultValue(300)->end()
                    ->enumNode('platform_policy')
                        ->values(array_map(static fn (PlatformPolicy $p): string => $p->value, PlatformPolicy::cases()))
                        ->defaultValue(PlatformPolicy::Listed->value)
                    ->end()
                    ->arrayNode('allowed_profile_hosts')
                        ->scalarPrototype()->end()
                        ->defaultValue([])
                    ->end()
                    ->arrayNode('allowed_agent_domains')
                        ->scalarPrototype()->end()
                        ->defaultValue([])
                    ->end()
                    ->integerNode('max_request_body_bytes')->min(1)->defaultValue(262144)->end()
                    ->booleanNode('ap2_enabled')->defaultFalse()->end()
                ->end()
            ->end()
        ->end();
    }

    private function addTransportSection(ArrayNodeDefinition $root): void
    {
        $root->children()
            ->arrayNode('transport')
                ->addDefaultsIfNotSet()
                ->children()
                    ->arrayNode('enabled')
                        ->enumPrototype()
                            ->values(array_map(static fn (Transport $t): string => $t->value, Transport::cases()))
                        ->end()
                        ->defaultValue([Transport::Rest->value])
                    ->end()
                    ->arrayNode('endpoints')
                        ->useAttributeAsKey('transport')
                        ->scalarPrototype()->end()
                        ->defaultValue([])
                    ->end()
                    ->arrayNode('version_endpoints')
                        ->info('Protocol version => transport => endpoint, for a version whose profile advertises another endpoint than "endpoints".')
                        ->useAttributeAsKey('version')
                        // Versions are dates; Symfony would otherwise turn "2026-04-08" into "2026_04_08".
                        ->normalizeKeys(false)
                        ->arrayPrototype()
                            ->useAttributeAsKey('transport')
                            ->scalarPrototype()->end()
                        ->end()
                        ->defaultValue([])
                    ->end()
                    ->arrayNode('allowed_embedded_origins')
                        ->scalarPrototype()->end()
                        ->defaultValue([])
                    ->end()
                    ->arrayNode('embedded_frame_ancestors')
                        ->info('Origins allowed to frame the embedded pages ("frame-ancestors" CSP). Empty falls back to "allowed_embedded_origins", then to "security.allowed_agent_domains".')
                        ->scalarPrototype()->end()
                        ->defaultValue([])
                    ->end()
                    ->arrayNode('embedded_delegations')
                        ->info('Delegations the embedded pages can hand to a host, for example "payment.credential", "fulfillment.address_change" or "window.open". Published as "config.delegate" of the embedded service in the discovery profile; each response confirms the delegations of its own session.')
                        ->scalarPrototype()->end()
                        ->defaultValue([])
                    ->end()
                ->end()
            ->end()
        ->end();
    }

    private function addDiscoverySection(ArrayNodeDefinition $root): void
    {
        $root->children()
            ->arrayNode('discovery')
                ->addDefaultsIfNotSet()
                ->children()
                    ->integerNode('profile_cache_max_age')->min(60)->defaultValue(300)->end()
                    ->integerNode('platform_profile_cache_ttl')->min(60)->defaultValue(600)->end()
                    ->integerNode('platform_profile_cache_max_entries')->min(1)->defaultValue(1000)->end()
                    ->booleanNode('development_mode')->defaultFalse()->end()
                    ->arrayNode('budget')
                        ->addDefaultsIfNotSet()
                        ->children()
                            ->integerNode('max_fetches_per_window')->min(1)->defaultValue(60)->end()
                            ->integerNode('window_seconds')->min(1)->defaultValue(60)->end()
                            ->integerNode('backoff_base_seconds')->min(1)->defaultValue(30)->end()
                            ->integerNode('backoff_max_seconds')->min(1)->defaultValue(3600)->end()
                        ->end()
                    ->end()
                ->end()
            ->end()
        ->end();
    }

    private function addIdempotencyAndWebhooksSection(ArrayNodeDefinition $root): void
    {
        $root->children()
            ->arrayNode('idempotency')
                ->addDefaultsIfNotSet()
                ->children()
                    ->booleanNode('required')->defaultFalse()->end()
                    ->integerNode('ttl_seconds')->min(1)->defaultValue(86400)->end()
                    ->integerNode('max_stored_response_bytes')->min(1)->defaultValue(262144)->end()
                ->end()
            ->end()
            ->arrayNode('webhooks')
                ->addDefaultsIfNotSet()
                ->children()
                    ->integerNode('timeout_seconds')->min(1)->defaultValue(10)->end()
                    ->integerNode('max_response_body_bytes')->min(1)->defaultValue(262144)->end()
                    ->integerNode('max_retries')->min(0)->defaultValue(3)->end()
                ->end()
            ->end()
        ->end();
    }

    private function addSigningKeysAndOAuthSection(ArrayNodeDefinition $root): void
    {
        $root->children()
            ->arrayNode('signing_keys')
                ->addDefaultsIfNotSet()
                ->children()
                    ->scalarNode('default_kid')->defaultValue('default')->end()
                    ->enumNode('algorithm')
                        ->info('Default --alg of ucp:signing-keys:generate.')
                        ->values(array_map(static fn (SignatureAlgorithm $a): string => $a->value, SignatureAlgorithm::cases()))
                        ->defaultValue(SignatureAlgorithm::Es256->value)
                    ->end()
                    ->scalarNode('retire_after')
                        ->info('Ignored: nothing rotates an active key automatically. Retire keys with ucp:signing-keys:retire.')
                        ->defaultValue('P30D')
                        ->setDeprecated('ucp-php-sdk/symfony-bundle', '1.0.0', 'The "%node%" option at "%path%" is ignored: nothing rotates an active key automatically. Retire keys with "ucp:signing-keys:retire" and remove the option.')
                    ->end()
                    ->scalarNode('retired_retention')->defaultValue('P30D')->end()
                ->end()
            ->end()
            ->arrayNode('oauth')
                ->addDefaultsIfNotSet()
                ->children()
                    ->integerNode('authorization_code_ttl_seconds')->min(1)->defaultValue(600)->end()
                    ->scalarNode('issuer')->defaultNull()->end()
                ->end()
            ->end()
        ->end();
    }

    private function addStorageAndAgentCardSection(ArrayNodeDefinition $root): void
    {
        $root->children()
            ->arrayNode('storage')
                ->addDefaultsIfNotSet()
                ->children()
                    ->scalarNode('dsn')->defaultValue('sqlite:///:memory:')->end()
                    ->scalarNode('connection_service')->defaultNull()->end()
                    ->scalarNode('encryption_secret')
                        ->info('Secret for encrypting SDK state at rest. Falls back to %kernel.secret% when unset.')
                        ->defaultNull()
                    ->end()
                ->end()
            ->end()
            ->arrayNode('agent_card')
                ->addDefaultsIfNotSet()
                ->children()
                    ->scalarNode('name')->defaultValue('Universal Commerce Protocol Merchant')->end()
                    ->scalarNode('description')->defaultValue('Commerce agent supporting UCP capabilities.')->end()
                ->end()
            ->end()
        ->end();
    }
}
