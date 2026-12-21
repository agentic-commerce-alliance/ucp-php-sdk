<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\DependencyInjection;

use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface as SymfonyEventDispatcherInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Error\JsonRpcErrorRenderer;
use Ucp\Sdk\Error\RestErrorRenderer;
use Ucp\Sdk\Internal\Discovery\DefaultAgentKeyDirectoryFetcher;
use Ucp\Sdk\Internal\Discovery\DefaultAgentProfileFetcher;
use Ucp\Sdk\Internal\Discovery\DiscoveryDocumentFetcher;
use Ucp\Sdk\Internal\Negotiation\DefaultCapabilityNegotiator;
use Ucp\Sdk\Internal\Profile\DefaultProfileBuilder;
use Ucp\Sdk\Internal\Webhook\DefaultOrderWebhookPublisher;
use Ucp\Sdk\Internal\Webhook\WebhookDeliverer;
use Ucp\Sdk\Kernel\Operation\A2aTransportBinding;
use Ucp\Sdk\Kernel\Operation\CapabilityModuleInterface;
use Ucp\Sdk\Kernel\Operation\McpTransportBinding;
use Ucp\Sdk\Kernel\Operation\OperationRegistry;
use Ucp\Sdk\Kernel\Operation\RestTransportBinding;
use Ucp\Sdk\Kernel\Operation\ToolDescriptorGenerator;
use Ucp\Sdk\Kernel\Operation\TransportBindingInterface;
use Ucp\Sdk\Kernel\Operation\UcpOperationBus;
use Ucp\Sdk\Kernel\PaymentHandlerSourceInterface;
use Ucp\Sdk\Kernel\Pipeline\AgentProfileStage;
use Ucp\Sdk\Kernel\Pipeline\BodySizeLimitStage;
use Ucp\Sdk\Kernel\Pipeline\CapabilityNegotiationStage;
use Ucp\Sdk\Kernel\Pipeline\IdempotencyStage;
use Ucp\Sdk\Kernel\Pipeline\IdentityStage;
use Ucp\Sdk\Kernel\Pipeline\JsonRpcEnvelopeStage;
use Ucp\Sdk\Kernel\Pipeline\OperationDispatchStage;
use Ucp\Sdk\Kernel\Pipeline\OperationResolutionStage;
use Ucp\Sdk\Kernel\Pipeline\PipelineStageInterface;
use Ucp\Sdk\Kernel\Pipeline\PlatformVersionGuard;
use Ucp\Sdk\Kernel\Pipeline\ProtocolVersionStage;
use Ucp\Sdk\Kernel\Pipeline\ResponseSigningStage;
use Ucp\Sdk\Kernel\Pipeline\SignatureVerificationStage;
use Ucp\Sdk\Kernel\Pipeline\TransportAvailabilityStage;
use Ucp\Sdk\Kernel\ResponseEnvelopeAssembler;
use Ucp\Sdk\Kernel\ResponseSealerInterface;
use Ucp\Sdk\Kernel\UcpKernel;
use Ucp\Sdk\Module\IdentityLinkingModule;
use Ucp\Sdk\Module\PermalinkModule;
use Ucp\Sdk\Protocol\ProtocolPackRegistry;
use Ucp\Sdk\Protocol\Version\V20260408\ProtocolPack as ProtocolPack20260408;
use Ucp\Sdk\Protocol\Version\V20260825\ProtocolPack as ProtocolPack20260825;
use Ucp\Sdk\Provider\Extension\CheckoutExtensionInterface;
use Ucp\Sdk\Provider\Extension\CheckoutSplitPaymentsExtension;
use Ucp\Sdk\Provider\Extension\OrderWebhookEnricherInterface;
use Ucp\Sdk\Provider\IdentityLinkingTokenVerifierInterface;
use Ucp\Sdk\Provider\PaymentHandlerCatalog;
use Ucp\Sdk\Provider\PaymentHandlerInterface;
use Ucp\Sdk\Repository\AgentKeyDirectoryCacheRepositoryInterface;
use Ucp\Sdk\Repository\DiscoveryBudgetRepositoryInterface;
use Ucp\Sdk\Repository\IdempotencyRepositoryInterface;
use Ucp\Sdk\Repository\ManagedSigningKeyRepositoryInterface;
use Ucp\Sdk\Repository\OAuthStateRepositoryInterface;
use Ucp\Sdk\Repository\PlatformProfileCacheRepositoryInterface;
use Ucp\Sdk\Repository\SignatureNonceRepositoryInterface;
use Ucp\Sdk\Security\DefaultSigningKeyManager;
use Ucp\Sdk\Security\SdJwtMandateVerifier;
use Ucp\Sdk\Service\AgentKeyDirectoryFetcherInterface;
use Ucp\Sdk\Service\AgentProfileFetcherInterface;
use Ucp\Sdk\Service\CapabilityNegotiatorInterface;
use Ucp\Sdk\Service\ClockInterface;
use Ucp\Sdk\Service\DiagnosticLoggerInterface;
use Ucp\Sdk\Service\DiscoveryHttpClientInterface;
use Ucp\Sdk\Service\EventDispatcherInterface;
use Ucp\Sdk\Service\OrderWebhookPublisherInterface;
use Ucp\Sdk\Service\ProfileBuilderInterface;
use Ucp\Sdk\Service\PublicRequestUriResolverInterface;
use Ucp\Sdk\Service\RuntimeConfigResolverInterface;
use Ucp\Sdk\Service\SchemaValidatorInterface;
use Ucp\Sdk\Service\SigningKeyManagerInterface;
use Ucp\Sdk\Service\SystemClock;
use Ucp\Sdk\Service\WebhookTransportInterface;
use Ucp\Sdk\Symfony\Bridge\A2aAgentCardBuilder;
use Ucp\Sdk\Symfony\Bridge\EmbeddedPageAuthenticatorInterface;
use Ucp\Sdk\Symfony\Bridge\EmbeddedPageRendererInterface;
use Ucp\Sdk\Symfony\Bridge\OAuthAuthorizationFlow;
use Ucp\Sdk\Symfony\Bridge\PsrDiagnosticLogger;
use Ucp\Sdk\Symfony\Bridge\PublishedSigningKeysResolver;
use Ucp\Sdk\Symfony\Bridge\RawRequestUriExtractor;
use Ucp\Sdk\Symfony\Bridge\RequestUriExtractorInterface;
use Ucp\Sdk\Symfony\Bridge\StaticRuntimeConfigResolver;
use Ucp\Sdk\Symfony\Bridge\SymfonyDiscoveryHttpClient;
use Ucp\Sdk\Symfony\Bridge\SymfonyEventDispatcherBridge;
use Ucp\Sdk\Symfony\Bridge\SymfonyHttpBridge;
use Ucp\Sdk\Symfony\Bridge\SymfonyPublicRequestUriResolver;
use Ucp\Sdk\Symfony\Bridge\SymfonyWebhookTransport;
use Ucp\Sdk\Symfony\Command\DevRequestCommand;
use Ucp\Sdk\Symfony\Command\ProfileValidateCommand;
use Ucp\Sdk\Symfony\Command\SigningKeyDeleteCommand;
use Ucp\Sdk\Symfony\Command\SigningKeyGenerateCommand;
use Ucp\Sdk\Symfony\Command\SigningKeyListCommand;
use Ucp\Sdk\Symfony\Command\SigningKeyRetireCommand;
use Ucp\Sdk\Symfony\Command\SigningKeyShowPublicCommand;
use Ucp\Sdk\Symfony\Command\StorageBootstrapCommand;
use Ucp\Sdk\Symfony\Command\StorageCleanupCommand;
use Ucp\Sdk\Symfony\Controller\A2aController;
use Ucp\Sdk\Symfony\Controller\DiscoveryController;
use Ucp\Sdk\Symfony\Controller\EmbeddedController;
use Ucp\Sdk\Symfony\Controller\OAuthController;
use Ucp\Sdk\Symfony\Controller\PermalinkController;
use Ucp\Sdk\Symfony\Controller\RestFrontController;
use Ucp\Sdk\Symfony\Routing\DynamicVersionRouteLoader;
use Ucp\Sdk\Symfony\Storage\ConnectionFactory;
use Ucp\Sdk\Symfony\Storage\DefaultSecretEncryptor;
use Ucp\Sdk\Symfony\Storage\DoctrineDbalAgentKeyDirectoryCacheRepository;
use Ucp\Sdk\Symfony\Storage\DoctrineDbalDiscoveryBudgetRepository;
use Ucp\Sdk\Symfony\Storage\DoctrineDbalIdempotencyRepository;
use Ucp\Sdk\Symfony\Storage\DoctrineDbalOAuthStateRepository;
use Ucp\Sdk\Symfony\Storage\DoctrineDbalPlatformProfileCacheRepository;
use Ucp\Sdk\Symfony\Storage\DoctrineDbalSignatureNonceRepository;
use Ucp\Sdk\Symfony\Storage\DoctrineDbalSigningKeyRepository;
use Ucp\Sdk\Symfony\Storage\SchemaBootstrapper;
use Ucp\Sdk\Symfony\Storage\SecretEncryptorInterface;
use Ucp\Sdk\Symfony\Storage\StorageCleanupService;
use Ucp\Sdk\Symfony\Storage\StorageRepositories;
use Ucp\Sdk\Symfony\Storage\StorageRetention;
use Ucp\Sdk\Symfony\Validation\OpisSchemaValidator;

/**
 * Registers all UCP PHP SDK v1 services, DBAL storage adapters, pipeline stages, controllers,
 * dynamic multi-version router, and CLI commands.
 */
final class UcpSdkExtension extends Extension
{
    private const TAG_STAGE = 'ucp_sdk.pipeline_stage';
    private const TAG_BINDING = 'ucp_sdk.transport_binding';
    private const TAG_PAYMENT_HANDLER = 'ucp_sdk.payment_handler';
    private const TAG_WEBHOOK_ENRICHER = 'ucp_sdk.webhook_enricher';
    private const TAG_EMBEDDED_RENDERER = 'ucp_sdk.embedded_renderer';
    private const TAG_EMBEDDED_AUTHENTICATOR = 'ucp_sdk.embedded_authenticator';

    public function load(array $configs, ContainerBuilder $container): void
    {
        /** @var array<string, mixed> $config */
        $config = $this->processConfiguration(new Configuration(), $configs);

        $this->registerAutoconfiguration($container);
        $this->registerConfigAndInfrastructure($container, $config);
        $this->registerStorage($container, $config);
        $this->registerProtocolAndKernel($container);
        $this->registerWebhooks($container);
        $this->registerControllersAndRouting($container, $config);
        $this->registerCommands($container);
    }

    private function registerAutoconfiguration(ContainerBuilder $container): void
    {
        $container->registerForAutoconfiguration(CapabilityModuleInterface::class)->addTag(RegisterCapabilityModulesPass::TAG_MODULE);
        $container->registerForAutoconfiguration(CheckoutExtensionInterface::class)->addTag(RegisterCapabilityModulesPass::TAG_CHECKOUT_EXTENSION);
        $container->registerForAutoconfiguration(ResponseSealerInterface::class)->addTag(RegisterCapabilityModulesPass::TAG_RESPONSE_SEALER);
        $container->registerForAutoconfiguration(PipelineStageInterface::class)->addTag(self::TAG_STAGE);
        $container->registerForAutoconfiguration(TransportBindingInterface::class)->addTag(self::TAG_BINDING);
        $container->registerForAutoconfiguration(PaymentHandlerInterface::class)->addTag(self::TAG_PAYMENT_HANDLER);
        $container->registerForAutoconfiguration(OrderWebhookEnricherInterface::class)->addTag(self::TAG_WEBHOOK_ENRICHER);
        $container->registerForAutoconfiguration(EmbeddedPageRendererInterface::class)->addTag(self::TAG_EMBEDDED_RENDERER);
        $container->registerForAutoconfiguration(EmbeddedPageAuthenticatorInterface::class)->addTag(self::TAG_EMBEDDED_AUTHENTICATOR);
    }

    /**
     * @param array<string, mixed> $config
     */
    private function registerConfigAndInfrastructure(ContainerBuilder $container, array $config): void
    {
        $protocol = is_array($config['protocol'] ?? null) ? $config['protocol'] : [];
        $deriveBaseUri = ! is_string($protocol['base_uri'] ?? null) || trim($protocol['base_uri']) === '';

        $container->setDefinition(RuntimeConfig::class, (new Definition(RuntimeConfig::class, [$config]))->setFactory([RuntimeConfigFactory::class, 'create']));

        $container->setDefinition(SystemClock::class, new Definition(SystemClock::class));
        $container->setAlias(ClockInterface::class, SystemClock::class);

        $container->setDefinition(PsrDiagnosticLogger::class, new Definition(PsrDiagnosticLogger::class, [new Reference(LoggerInterface::class, ContainerInterface::NULL_ON_INVALID_REFERENCE)]));
        $container->setAlias(DiagnosticLoggerInterface::class, PsrDiagnosticLogger::class);

        $container->setDefinition(SymfonyEventDispatcherBridge::class, new Definition(SymfonyEventDispatcherBridge::class, [new Reference(SymfonyEventDispatcherInterface::class, ContainerInterface::NULL_ON_INVALID_REFERENCE)]));
        $container->setAlias(EventDispatcherInterface::class, SymfonyEventDispatcherBridge::class);

        $container->setDefinition(SymfonyPublicRequestUriResolver::class, new Definition(SymfonyPublicRequestUriResolver::class, [new Reference(RuntimeConfig::class)]));
        $container->setAlias(PublicRequestUriResolverInterface::class, SymfonyPublicRequestUriResolver::class);

        $container->setDefinition(RawRequestUriExtractor::class, new Definition(RawRequestUriExtractor::class));
        $container->setAlias(RequestUriExtractorInterface::class, RawRequestUriExtractor::class);
        $container->setDefinition(SymfonyHttpBridge::class, new Definition(SymfonyHttpBridge::class, [new Reference(RequestUriExtractorInterface::class)]));

        $container->setDefinition(StaticRuntimeConfigResolver::class, new Definition(StaticRuntimeConfigResolver::class, [new Reference(RuntimeConfig::class), new Reference(PublicRequestUriResolverInterface::class), $deriveBaseUri]));
        $container->setAlias(RuntimeConfigResolverInterface::class, StaticRuntimeConfigResolver::class);

        $container->setDefinition(DefaultSigningKeyManager::class, new Definition(DefaultSigningKeyManager::class, ['$clock' => new Reference(ClockInterface::class)]));
        $container->setAlias(SigningKeyManagerInterface::class, DefaultSigningKeyManager::class);

        $container->setDefinition(SdJwtMandateVerifier::class, new Definition(SdJwtMandateVerifier::class, [new Reference(ClockInterface::class)]));
        // Refuses several instruments unless split_payments was negotiated; an application service
        // with this id replaces it, for example to pass a SplitPaymentConfig.
        $container->setDefinition(CheckoutSplitPaymentsExtension::class, (new Definition(CheckoutSplitPaymentsExtension::class))->addTag(RegisterCapabilityModulesPass::TAG_CHECKOUT_EXTENSION));

        $container->setDefinition(OpisSchemaValidator::class, new Definition(OpisSchemaValidator::class));
        $container->setAlias(SchemaValidatorInterface::class, OpisSchemaValidator::class);

        $httpClientRef = new Reference(HttpClientInterface::class, ContainerInterface::NULL_ON_INVALID_REFERENCE);
        $container->setDefinition(SymfonyDiscoveryHttpClient::class, new Definition(SymfonyDiscoveryHttpClient::class, [$httpClientRef]));
        $container->setAlias(DiscoveryHttpClientInterface::class, SymfonyDiscoveryHttpClient::class);

        $container->setDefinition(SymfonyWebhookTransport::class, new Definition(SymfonyWebhookTransport::class, [$httpClientRef]));
        $container->setAlias(WebhookTransportInterface::class, SymfonyWebhookTransport::class);
    }

    /**
     * @param array<string, mixed> $config
     */
    private function registerStorage(ContainerBuilder $container, array $config): void
    {
        $storage = self::section($config, 'storage');
        $connRef = $this->registerStorageConnection($container, $storage);

        // No built-in fallback: a value published in this repository would decrypt every
        // adopter's private signing keys. `%kernel.secret%` is per installation, and an empty one
        // makes DefaultSecretEncryptor throw rather than encrypt with a guessable key.
        $secret = self::stringValue($storage, 'encryption_secret', '');
        if ($secret === '') {
            $secret = '%kernel.secret%';
        }

        $container->setDefinition(DefaultSecretEncryptor::class, new Definition(DefaultSecretEncryptor::class, [$secret]));
        $container->setAlias(SecretEncryptorInterface::class, DefaultSecretEncryptor::class);
        $container->setDefinition(SchemaBootstrapper::class, new Definition(SchemaBootstrapper::class, [$connRef]));

        $this->registerRepositories($container, $connRef, $config);
    }

    /**
     * @param array<string, mixed> $storage
     */
    private function registerStorageConnection(ContainerBuilder $container, array $storage): Reference
    {
        $connectionId = 'ucp_sdk.storage.connection';
        $connectionService = self::stringValue($storage, 'connection_service', '');

        if ($connectionService !== '') {
            $container->setAlias($connectionId, $connectionService);
        } else {
            $dsn = self::stringValue($storage, 'dsn', 'sqlite:///:memory:');
            $container->setDefinition($connectionId, (new Definition(Connection::class, [$dsn]))->setFactory([ConnectionFactory::class, 'create']));
        }

        return new Reference($connectionId);
    }

    /**
     * @param array<string, mixed> $config
     */
    private function registerRepositories(ContainerBuilder $container, Reference $connRef, array $config): void
    {
        $discovery = self::section($config, 'discovery');
        $idempotency = self::section($config, 'idempotency');
        $oauth = self::section($config, 'oauth');
        $signingKeys = self::section($config, 'signing_keys');

        $maxEntries = self::intValue($discovery, 'platform_profile_cache_max_entries', 1000);
        $idemTtl = self::intValue($idempotency, 'ttl_seconds', 86400);
        $oauthTtl = self::intValue($oauth, 'authorization_code_ttl_seconds', 600);
        $retiredRetention = self::stringValue($signingKeys, 'retired_retention', 'P30D');

        $container->setDefinition(DoctrineDbalSigningKeyRepository::class, new Definition(DoctrineDbalSigningKeyRepository::class, [$connRef, new Reference(SecretEncryptorInterface::class)]));
        $container->setAlias(ManagedSigningKeyRepositoryInterface::class, DoctrineDbalSigningKeyRepository::class);

        $container->setDefinition(DoctrineDbalSignatureNonceRepository::class, new Definition(DoctrineDbalSignatureNonceRepository::class, [$connRef, new Reference(ClockInterface::class)]));
        $container->setAlias(SignatureNonceRepositoryInterface::class, DoctrineDbalSignatureNonceRepository::class);

        $container->setDefinition(DoctrineDbalPlatformProfileCacheRepository::class, new Definition(DoctrineDbalPlatformProfileCacheRepository::class, [$connRef, $maxEntries]));
        $container->setAlias(PlatformProfileCacheRepositoryInterface::class, DoctrineDbalPlatformProfileCacheRepository::class);

        $container->setDefinition(DoctrineDbalAgentKeyDirectoryCacheRepository::class, new Definition(DoctrineDbalAgentKeyDirectoryCacheRepository::class, [$connRef, $maxEntries]));
        $container->setAlias(AgentKeyDirectoryCacheRepositoryInterface::class, DoctrineDbalAgentKeyDirectoryCacheRepository::class);

        $container->setDefinition(DoctrineDbalOAuthStateRepository::class, new Definition(DoctrineDbalOAuthStateRepository::class, [$connRef, new Reference(SecretEncryptorInterface::class), new Reference(ClockInterface::class), $oauthTtl]));
        $container->setAlias(OAuthStateRepositoryInterface::class, DoctrineDbalOAuthStateRepository::class);

        $container->setDefinition(DoctrineDbalIdempotencyRepository::class, new Definition(DoctrineDbalIdempotencyRepository::class, [$connRef, new Reference(SecretEncryptorInterface::class), new Reference(ClockInterface::class), $idemTtl]));
        $container->setAlias(IdempotencyRepositoryInterface::class, DoctrineDbalIdempotencyRepository::class);

        $container->setDefinition(DoctrineDbalDiscoveryBudgetRepository::class, new Definition(DoctrineDbalDiscoveryBudgetRepository::class, [$connRef]));
        $container->setAlias(DiscoveryBudgetRepositoryInterface::class, DoctrineDbalDiscoveryBudgetRepository::class);

        $container->setDefinition(StorageRepositories::class, new Definition(StorageRepositories::class, [
            new Reference(OAuthStateRepositoryInterface::class),
            new Reference(IdempotencyRepositoryInterface::class),
            new Reference(PlatformProfileCacheRepositoryInterface::class),
            new Reference(AgentKeyDirectoryCacheRepositoryInterface::class),
            new Reference(SignatureNonceRepositoryInterface::class),
            new Reference(ManagedSigningKeyRepositoryInterface::class),
            new Reference(DiscoveryBudgetRepositoryInterface::class),
        ]));
        $container->setDefinition(StorageRetention::class, new Definition(StorageRetention::class, [3600, $retiredRetention]));
        $container->setDefinition(StorageCleanupService::class, new Definition(StorageCleanupService::class, [new Reference(StorageRepositories::class), new Reference(ClockInterface::class), new Reference(StorageRetention::class)]));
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
    private static function stringValue(array $source, string $key, string $default): string
    {
        return is_string($source[$key] ?? null) ? $source[$key] : $default;
    }

    /**
     * @param array<string, mixed> $source
     */
    private static function intValue(array $source, string $key, int $default): int
    {
        return is_int($source[$key] ?? null) ? $source[$key] : $default;
    }

    private function registerProtocolAndKernel(ContainerBuilder $container): void
    {
        $container->setDefinition(ProtocolPack20260825::class, new Definition(ProtocolPack20260825::class));
        $container->setDefinition(ProtocolPack20260408::class, new Definition(ProtocolPack20260408::class));
        $container->setDefinition(ProtocolPackRegistry::class, new Definition(ProtocolPackRegistry::class, [[
            new Reference(ProtocolPack20260825::class),
            new Reference(ProtocolPack20260408::class),
        ]]));

        $container->setDefinition(OperationRegistry::class, new Definition(OperationRegistry::class, [new TaggedIteratorArgument(RegisterCapabilityModulesPass::TAG_MODULE)]));
        $container->setDefinition(ToolDescriptorGenerator::class, new Definition(ToolDescriptorGenerator::class));

        $container->setDefinition(PaymentHandlerCatalog::class, new Definition(PaymentHandlerCatalog::class, [new TaggedIteratorArgument(self::TAG_PAYMENT_HANDLER)]));
        $container->setAlias(PaymentHandlerSourceInterface::class, PaymentHandlerCatalog::class);

        $container->setDefinition(ResponseEnvelopeAssembler::class, new Definition(ResponseEnvelopeAssembler::class, [
            new Reference(PaymentHandlerSourceInterface::class),
            new TaggedIteratorArgument(RegisterCapabilityModulesPass::TAG_RESPONSE_SEALER),
        ]));
        $container->setDefinition(RestErrorRenderer::class, new Definition(RestErrorRenderer::class));
        $container->setDefinition(JsonRpcErrorRenderer::class, new Definition(JsonRpcErrorRenderer::class));
        $container->setDefinition(UcpOperationBus::class, new Definition(UcpOperationBus::class, [
            new Reference(OperationRegistry::class),
            new Reference(SchemaValidatorInterface::class),
            new Reference(ResponseEnvelopeAssembler::class),
        ]));

        $container->setDefinition('ucp_sdk.discovery.profile_documents', new Definition(DiscoveryDocumentFetcher::class, [
            new Reference(DiscoveryHttpClientInterface::class),
            new Reference(PlatformProfileCacheRepositoryInterface::class),
            new Reference(DiscoveryBudgetRepositoryInterface::class),
            new Reference(ClockInterface::class),
        ]));
        $container->setDefinition('ucp_sdk.discovery.key_documents', new Definition(DiscoveryDocumentFetcher::class, [
            new Reference(DiscoveryHttpClientInterface::class),
            new Reference(AgentKeyDirectoryCacheRepositoryInterface::class),
            new Reference(DiscoveryBudgetRepositoryInterface::class),
            new Reference(ClockInterface::class),
        ]));

        $container->setDefinition(DefaultAgentProfileFetcher::class, new Definition(DefaultAgentProfileFetcher::class, [
            new Reference('ucp_sdk.discovery.profile_documents'),
            new Reference(SchemaValidatorInterface::class),
        ]));
        $container->setAlias(AgentProfileFetcherInterface::class, DefaultAgentProfileFetcher::class);

        $container->setDefinition(DefaultAgentKeyDirectoryFetcher::class, new Definition(DefaultAgentKeyDirectoryFetcher::class, [
            new Reference('ucp_sdk.discovery.key_documents'),
        ]));
        $container->setAlias(AgentKeyDirectoryFetcherInterface::class, DefaultAgentKeyDirectoryFetcher::class);

        $container->setDefinition(DefaultProfileBuilder::class, new Definition(DefaultProfileBuilder::class, [
            new Reference(OperationRegistry::class),
            new TaggedIteratorArgument(self::TAG_PAYMENT_HANDLER),
        ]));
        $container->setAlias(ProfileBuilderInterface::class, DefaultProfileBuilder::class);

        $container->setDefinition(DefaultCapabilityNegotiator::class, new Definition(DefaultCapabilityNegotiator::class));
        $container->setAlias(CapabilityNegotiatorInterface::class, DefaultCapabilityNegotiator::class);

        $container->setDefinition(RestTransportBinding::class, (new Definition(RestTransportBinding::class, [new Reference(OperationRegistry::class)]))->addTag(self::TAG_BINDING));
        $container->setDefinition(A2aTransportBinding::class, (new Definition(A2aTransportBinding::class, [new Reference(OperationRegistry::class)]))->addTag(self::TAG_BINDING));
        $container->setDefinition(McpTransportBinding::class, (new Definition(McpTransportBinding::class, [new Reference(OperationRegistry::class)]))->addTag(self::TAG_BINDING));

        $this->registerPipelineStages($container);

        $container->setDefinition(UcpKernel::class, new Definition(UcpKernel::class, [
            new TaggedIteratorArgument(self::TAG_STAGE),
            new Reference(PublicRequestUriResolverInterface::class),
            new Reference(RuntimeConfigResolverInterface::class),
            new Reference(ResponseEnvelopeAssembler::class),
            new Reference(RestErrorRenderer::class),
            new Reference(JsonRpcErrorRenderer::class),
            new Reference(DiagnosticLoggerInterface::class),
        ]));
    }

    private function registerPipelineStages(ContainerBuilder $container): void
    {
        $container->setDefinition(TransportAvailabilityStage::class, (new Definition(TransportAvailabilityStage::class))->addTag(self::TAG_STAGE));
        $container->setDefinition(BodySizeLimitStage::class, (new Definition(BodySizeLimitStage::class))->addTag(self::TAG_STAGE));
        $container->setDefinition(JsonRpcEnvelopeStage::class, (new Definition(JsonRpcEnvelopeStage::class))->addTag(self::TAG_STAGE));
        $container->setDefinition(ProtocolVersionStage::class, (new Definition(ProtocolVersionStage::class, [new Reference(ProtocolPackRegistry::class), new Reference(EventDispatcherInterface::class)]))->addTag(self::TAG_STAGE));
        $container->setDefinition(PlatformVersionGuard::class, new Definition(PlatformVersionGuard::class, [new Reference(EventDispatcherInterface::class)]));
        $container->setDefinition(AgentProfileStage::class, (new Definition(AgentProfileStage::class, [new Reference(AgentProfileFetcherInterface::class), new Reference(PlatformVersionGuard::class)]))->addTag(self::TAG_STAGE));
        $container->setDefinition(SignatureVerificationStage::class, (new Definition(SignatureVerificationStage::class, [
            new Reference(ClockInterface::class),
            new Reference(DiagnosticLoggerInterface::class),
            new Reference(SignatureNonceRepositoryInterface::class),
            new Reference(AgentKeyDirectoryFetcherInterface::class),
        ]))->addTag(self::TAG_STAGE));
        $container->setDefinition(ResponseSigningStage::class, (new Definition(ResponseSigningStage::class, [
            new Reference(ManagedSigningKeyRepositoryInterface::class),
            new Reference(ClockInterface::class),
        ]))->addTag(self::TAG_STAGE));
        $container->setDefinition(OperationDispatchStage::class, (new Definition(OperationDispatchStage::class, [
            new Reference(UcpOperationBus::class),
            new TaggedIteratorArgument(self::TAG_BINDING),
        ]))->addTag(self::TAG_STAGE));
        $container->setDefinition(OperationResolutionStage::class, (new Definition(OperationResolutionStage::class, [new Reference(OperationDispatchStage::class)]))->addTag(self::TAG_STAGE));
        $container->setDefinition(IdentityStage::class, (new Definition(IdentityStage::class, [
            new Reference(OperationDispatchStage::class),
            new Reference(OperationRegistry::class),
            new Reference(IdentityLinkingModule::class, ContainerInterface::NULL_ON_INVALID_REFERENCE),
            new Reference(IdentityLinkingTokenVerifierInterface::class, ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ]))->addTag(self::TAG_STAGE));
        $container->setDefinition(IdempotencyStage::class, (new Definition(IdempotencyStage::class, [
            new Reference(IdempotencyRepositoryInterface::class),
            new Reference(OperationDispatchStage::class),
            new Reference(OperationRegistry::class),
        ]))->addTag(self::TAG_STAGE));
        $container->setDefinition(CapabilityNegotiationStage::class, (new Definition(CapabilityNegotiationStage::class, [
            new Reference(ProfileBuilderInterface::class),
            new Reference(CapabilityNegotiatorInterface::class),
            new Reference(OperationDispatchStage::class),
            new Reference(OperationRegistry::class),
        ]))->addTag(self::TAG_STAGE));
    }

    private function registerWebhooks(ContainerBuilder $container): void
    {
        $container->setDefinition(WebhookDeliverer::class, new Definition(WebhookDeliverer::class, [
            new Reference(WebhookTransportInterface::class),
            new Reference(ManagedSigningKeyRepositoryInterface::class),
            new Reference(ClockInterface::class),
        ]));
        $container->setDefinition(DefaultOrderWebhookPublisher::class, new Definition(DefaultOrderWebhookPublisher::class, [
            new Reference(ProtocolPackRegistry::class),
            new Reference(SchemaValidatorInterface::class),
            new Reference(WebhookDeliverer::class),
            new Reference(EventDispatcherInterface::class),
            new TaggedIteratorArgument(self::TAG_WEBHOOK_ENRICHER),
        ]));
        $container->setAlias(OrderWebhookPublisherInterface::class, DefaultOrderWebhookPublisher::class);
    }

    /**
     * @param array<string, mixed> $config
     */
    private function registerControllersAndRouting(ContainerBuilder $container, array $config): void
    {
        $card = is_array($config['agent_card'] ?? null) ? $config['agent_card'] : [];
        $agentName = is_string($card['name'] ?? null) ? $card['name'] : 'Universal Commerce Protocol Merchant';
        $agentDesc = is_string($card['description'] ?? null) ? $card['description'] : 'Commerce agent supporting UCP capabilities.';

        $container->setDefinition(PublishedSigningKeysResolver::class, (new Definition(PublishedSigningKeysResolver::class, [
            new Reference(ManagedSigningKeyRepositoryInterface::class),
            new Reference(SigningKeyManagerInterface::class),
        ]))->setPublic(true));

        $container->setDefinition(A2aAgentCardBuilder::class, new Definition(A2aAgentCardBuilder::class, [
            new Reference(ProtocolPackRegistry::class),
            new Reference(ProfileBuilderInterface::class),
            new Reference(OperationRegistry::class),
            $agentName,
            $agentDesc,
        ]));

        $container->setDefinition(DynamicVersionRouteLoader::class, (new Definition(DynamicVersionRouteLoader::class, [new Reference(ProtocolPackRegistry::class)]))->addTag('routing.loader'));

        $container->setDefinition(DiscoveryController::class, (new Definition(DiscoveryController::class, [
            new Reference(RuntimeConfigResolverInterface::class),
            new Reference(ProtocolPackRegistry::class),
            new Reference(ProfileBuilderInterface::class),
            new Reference(PublishedSigningKeysResolver::class),
            new Reference(RestErrorRenderer::class),
            new Reference(SymfonyHttpBridge::class),
        ]))->addTag('controller.service_arguments')->setPublic(true));

        $container->setDefinition(RestFrontController::class, (new Definition(RestFrontController::class, [new Reference(UcpKernel::class), new Reference(SymfonyHttpBridge::class)]))->addTag('controller.service_arguments')->setPublic(true));

        $container->setDefinition(A2aController::class, (new Definition(A2aController::class, [
            new Reference(UcpKernel::class),
            new Reference(RuntimeConfigResolverInterface::class),
            new Reference(A2aAgentCardBuilder::class),
            new Reference(RestErrorRenderer::class),
            new Reference(SymfonyHttpBridge::class),
        ]))->addTag('controller.service_arguments')->setPublic(true));

        $container->setDefinition(EmbeddedController::class, (new Definition(EmbeddedController::class, [
            new Reference(RuntimeConfigResolverInterface::class),
            new Reference(PublicRequestUriResolverInterface::class),
            new Reference(RestErrorRenderer::class),
            new Reference(SymfonyHttpBridge::class),
            new Reference(UcpOperationBus::class),
            new Reference(ProtocolPackRegistry::class),
            new Reference(DiagnosticLoggerInterface::class),
            new TaggedIteratorArgument(self::TAG_EMBEDDED_RENDERER),
            new TaggedIteratorArgument(self::TAG_EMBEDDED_AUTHENTICATOR),
        ]))->addTag('controller.service_arguments')->setPublic(true));

        $container->setDefinition(OAuthController::class, (new Definition(OAuthController::class, [
            new Reference(RuntimeConfigResolverInterface::class),
            new Reference(ProtocolPackRegistry::class),
            new Reference(RestErrorRenderer::class),
            new Reference(SymfonyHttpBridge::class),
            new Reference(IdentityLinkingModule::class, ContainerInterface::NULL_ON_INVALID_REFERENCE),
            new Reference(OAuthAuthorizationFlow::class, ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ]))->addTag('controller.service_arguments')->setPublic(true));

        $container->setDefinition(PermalinkController::class, (new Definition(PermalinkController::class, [
            new Reference(RuntimeConfigResolverInterface::class),
            new Reference(ProtocolPackRegistry::class),
            new Reference(RestErrorRenderer::class),
            new Reference(SymfonyHttpBridge::class),
            new Reference(PermalinkModule::class, ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ]))->addTag('controller.service_arguments')->setPublic(true));
    }

    private function registerCommands(ContainerBuilder $container): void
    {
        $container->setDefinition(SigningKeyGenerateCommand::class, (new Definition(SigningKeyGenerateCommand::class, [
            new Reference(SigningKeyManagerInterface::class),
            new Reference(ManagedSigningKeyRepositoryInterface::class),
            new Reference(ClockInterface::class),
            new Reference(RuntimeConfig::class),
        ]))->addTag('console.command'));

        $container->setDefinition(SigningKeyListCommand::class, (new Definition(SigningKeyListCommand::class, [
            new Reference(ManagedSigningKeyRepositoryInterface::class),
            new Reference(SigningKeyManagerInterface::class),
        ]))->addTag('console.command'));

        $container->setDefinition(SigningKeyShowPublicCommand::class, (new Definition(SigningKeyShowPublicCommand::class, [
            new Reference(ManagedSigningKeyRepositoryInterface::class),
            new Reference(SigningKeyManagerInterface::class),
        ]))->addTag('console.command'));

        $container->setDefinition(SigningKeyRetireCommand::class, (new Definition(SigningKeyRetireCommand::class, [
            new Reference(ManagedSigningKeyRepositoryInterface::class),
            new Reference(RuntimeConfig::class),
            new Reference(ClockInterface::class),
        ]))->addTag('console.command'));

        $container->setDefinition(SigningKeyDeleteCommand::class, (new Definition(SigningKeyDeleteCommand::class, [
            new Reference(ManagedSigningKeyRepositoryInterface::class),
        ]))->addTag('console.command'));

        $container->setDefinition(StorageBootstrapCommand::class, (new Definition(StorageBootstrapCommand::class, [
            new Reference(SchemaBootstrapper::class),
        ]))->addTag('console.command'));

        $container->setDefinition(StorageCleanupCommand::class, (new Definition(StorageCleanupCommand::class, [
            new Reference(StorageCleanupService::class),
        ]))->addTag('console.command'));

        $container->setDefinition(DevRequestCommand::class, (new Definition(DevRequestCommand::class, [
            new Reference(UcpKernel::class),
            new Reference(RuntimeConfig::class),
        ]))->addTag('console.command'));

        $container->setDefinition(ProfileValidateCommand::class, (new Definition(ProfileValidateCommand::class, [
            new Reference(RuntimeConfig::class),
            new Reference(ProtocolPackRegistry::class),
            new Reference(ProfileBuilderInterface::class),
            new Reference(SchemaValidatorInterface::class),
            new Reference(PublishedSigningKeysResolver::class),
        ]))->addTag('console.command'));
    }
}
