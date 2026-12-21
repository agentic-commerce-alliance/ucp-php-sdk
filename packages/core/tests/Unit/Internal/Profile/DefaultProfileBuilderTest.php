<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Internal\Profile;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Config\ProtocolConfig;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Config\TransportConfig;
use Ucp\Sdk\Domain\Checkout\AvailablePaymentInstrument;
use Ucp\Sdk\Domain\Checkout\PaymentHandlerDescriptor;
use Ucp\Sdk\Domain\Common\JsonObject;
use Ucp\Sdk\Domain\Profile\ProfileEntity;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpCapability;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Internal\Profile\DefaultProfileBuilder;
use Ucp\Sdk\Kernel\Operation\CapabilityModuleInterface;
use Ucp\Sdk\Kernel\Operation\ConfiguredCapabilityModuleInterface;
use Ucp\Sdk\Kernel\Operation\OperationRegistry;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Module\LocationModule;
use Ucp\Sdk\Protocol\ProtocolPackInterface;
use Ucp\Sdk\Protocol\Version\V20260408\SpecMetadata as SpecMetadata20260408;
use Ucp\Sdk\Protocol\Version\V20260825\SpecMetadata as SpecMetadata20260825;
use Ucp\Sdk\Provider\LocationProviderInterface;
use Ucp\Sdk\Provider\PaymentHandlerInterface;

#[CoversClass(DefaultProfileBuilder::class)]
final class DefaultProfileBuilderTest extends TestCase
{
    /** @var list<string> */
    private array $capabilityIds = ['dev.ucp.shopping.checkout', 'dev.ucp.shopping.fulfillment'];

    /** @var list<RequestContext> */
    private array $handlerContexts = [];

    private DefaultProfileBuilder $builder;

    protected function setUp(): void
    {
        $module = $this->createMock(CapabilityModuleInterface::class);
        $module->method('capabilities')->willReturnCallback(fn (): array => $this->capabilityIds);
        $module->method('operations')->willReturn([]);

        $handler = $this->createMock(PaymentHandlerInterface::class);
        $handler->method('descriptor')->willReturnCallback(function (RequestContext $context): PaymentHandlerDescriptor {
            $this->handlerContexts[] = $context;

            return new PaymentHandlerDescriptor('dev.ucp.demo.card', 'card-1', '2026-08-25', 'https://ucp.dev/handlers/card', null, ['merchant_id' => 'm-1'], [new AvailablePaymentInstrument('card')]);
        });

        $silent = $this->createMock(PaymentHandlerInterface::class);
        $silent->method('descriptor')->willReturn(null);

        $this->builder = new DefaultProfileBuilder(new OperationRegistry([$module]), [$silent, $handler]);
    }

    #[Test]
    public function thePrimaryProfileListsTheOtherVersionsInDateOrderAndServesTheUnversionedEndpoints(): void
    {
        $config = $this->config(['2025-12-01' => 'https://elsewhere.example/.well-known/ucp/2025-12-01']);

        $profile = $this->builder->build($config, $this->pack(UcpProtocolVersion::V20260825));

        self::assertSame([
            '2025-12-01' => 'https://elsewhere.example/.well-known/ucp/2025-12-01',
            '2026-04-08' => 'https://shop.example/.well-known/ucp/2026-04-08',
        ], $profile->supportedVersions);
        self::assertSame([
            ['transport' => 'rest', 'endpoint' => 'https://shop.example/ucp/v1'],
            ['transport' => 'a2a', 'endpoint' => 'https://shop.example/.well-known/agent-card.json'],
            ['transport' => 'embedded'],
        ], array_map(static fn (ProfileEntity $service): array => $service->members, $profile->services['dev.ucp.shopping']));
    }

    #[Test]
    public function anOlderVersionProfileServesVersionedEndpointsAndListsNoOtherVersions(): void
    {
        $profile = $this->builder->build($this->config(), $this->pack(UcpProtocolVersion::V20260408));

        self::assertSame([], $profile->supportedVersions);
        self::assertSame([
            ['transport' => 'rest', 'endpoint' => 'https://shop.example/ucp/2026-04-08/v1'],
            ['transport' => 'a2a', 'endpoint' => 'https://shop.example/ucp/2026-04-08/agent-card.json'],
            ['transport' => 'embedded'],
        ], array_map(static fn (ProfileEntity $service): array => $service->members, $profile->services['dev.ucp.shopping']));
    }

    #[Test]
    public function aBusinessWithoutLocationPublishesOnlyTheShoppingService(): void
    {
        $profile = $this->builder->build($this->config(), $this->pack(UcpProtocolVersion::V20260825));

        self::assertSame(['dev.ucp.shopping'], array_keys($profile->services));
    }

    #[Test]
    public function theCommonServiceOnlyListsTheTransportsTheCommonSchemasDefine(): void
    {
        $builder = new DefaultProfileBuilder(new OperationRegistry([new LocationModule($this->createMock(LocationProviderInterface::class))]));

        $profile = $builder->build($this->config(), $this->pack(UcpProtocolVersion::V20260825));

        self::assertSame(['dev.ucp.shopping', 'dev.ucp.common'], array_keys($profile->services));
        self::assertSame(
            [['transport' => 'rest', 'endpoint' => 'https://shop.example/ucp/v1']],
            array_map(static fn (ProfileEntity $service): array => $service->members, $profile->services['dev.ucp.common']),
        );
    }

    #[Test]
    public function restrictingTheEnabledCapabilitiesAwayFromLocationDropsTheCommonService(): void
    {
        $builder = new DefaultProfileBuilder(new OperationRegistry([new LocationModule($this->createMock(LocationProviderInterface::class))]));
        $config = RuntimeConfig::builder('https://shop.example')
            ->withProtocol(new ProtocolConfig('https://shop.example', enabledCapabilities: ['dev.ucp.shopping.checkout']))
            ->build();

        $profile = $builder->build($config, $this->pack(UcpProtocolVersion::V20260825));

        self::assertSame(['dev.ucp.shopping'], array_keys($profile->services));
    }

    #[Test]
    public function eachVersionAdvertisesItsOwnConfiguredEndpoint(): void
    {
        $config = RuntimeConfig::builder('https://shop.example')
            ->withProtocol(new ProtocolConfig('https://shop.example', UcpProtocolVersion::V20260825, [UcpProtocolVersion::V20260825, UcpProtocolVersion::V20260408]))
            ->withTransport(new TransportConfig(
                [Transport::Mcp],
                ['mcp' => 'https://shop.example/ucp/mcp'],
                versionEndpoints: ['2026-04-08' => ['mcp' => 'https://shop.example/ucp/2026-04-08/mcp']],
            ))
            ->build();

        $primary = $this->builder->build($config, $this->pack(UcpProtocolVersion::V20260825));
        $older = $this->builder->build($config, $this->pack(UcpProtocolVersion::V20260408));

        self::assertSame(['transport' => 'mcp', 'endpoint' => 'https://shop.example/ucp/mcp'], $primary->services['dev.ucp.shopping'][0]->members);
        self::assertSame(['transport' => 'mcp', 'endpoint' => 'https://shop.example/ucp/2026-04-08/mcp'], $older->services['dev.ucp.shopping'][0]->members);
    }

    #[Test]
    public function onlyTheEmbeddedServiceCarriesAnEmptyConfigObject(): void
    {
        $profile = $this->builder->build($this->config(), $this->pack(UcpProtocolVersion::V20260825));

        self::assertSame([null, null, true], array_map(
            static fn (ProfileEntity $service): ?bool => $service->config?->isEmpty(),
            $profile->services['dev.ucp.shopping'],
        ));
    }

    #[Test]
    public function theEmbeddedServicePublishesTheConfiguredDelegations(): void
    {
        $base = $this->config();
        $config = $base->toBuilder()->withTransport($base->transport->withEmbeddedDelegations(['payment.credential', 'window.open']))->build();

        $profile = $this->builder->build($config, $this->pack(UcpProtocolVersion::V20260825));

        self::assertSame(
            [null, null, ['delegate' => ['payment.credential', 'window.open']]],
            array_map(static fn (ProfileEntity $service): ?array => $service->config?->members, $profile->services['dev.ucp.shopping']),
        );
    }

    #[Test]
    public function paymentHandlersAreAskedWithAContextForTheProfileTheyArePublishedIn(): void
    {
        $config = $this->config();

        $primary = $this->builder->build($config, $this->pack(UcpProtocolVersion::V20260825));
        $this->builder->build($config, $this->pack(UcpProtocolVersion::V20260408));

        self::assertSame(
            ['https://shop.example/.well-known/ucp', 'https://shop.example/.well-known/ucp/2026-04-08'],
            array_map(static fn (RequestContext $context): string => $context->request->absoluteUri, $this->handlerContexts),
        );
        self::assertSame(['dev.ucp.demo.card'], array_keys($primary->paymentHandlers));
        self::assertEquals(
            [new ProfileEntity('dev.ucp.demo.card', '2026-08-25', 'card-1', 'https://ucp.dev/handlers/card', null, new JsonObject(['merchant_id' => 'm-1']), members: ['available_instruments' => [['type' => 'card']]])],
            $primary->paymentHandlers['dev.ucp.demo.card'],
        );
    }

    #[Test]
    public function enabledCapabilitiesLimitTheAdvertisedCapabilities(): void
    {
        $config = RuntimeConfig::builder('https://shop.example')
            ->withProtocol(new ProtocolConfig('https://shop.example', enabledCapabilities: ['dev.ucp.shopping.fulfillment']))
            ->build();

        $profile = $this->builder->build($config, $this->pack(UcpProtocolVersion::V20260825));

        self::assertSame(['dev.ucp.shopping.fulfillment'], array_keys($profile->capabilities));
    }

    #[Test]
    public function fulfillmentExtendsOnlyCheckoutByDefault(): void
    {
        $profile = $this->builder->build($this->config(), $this->pack(UcpProtocolVersion::V20260825));

        self::assertSame(['dev.ucp.shopping.checkout'], $profile->capabilities['dev.ucp.shopping.fulfillment'][0]->extends);
    }

    #[Test]
    public function aBusinessThatOptsInExtendsFulfillmentToCatalogSearchAndLookup(): void
    {
        $profile = $this->builder->build($this->config(fulfillmentOnCatalog: true), $this->pack(UcpProtocolVersion::V20260825));

        self::assertSame(
            ['dev.ucp.shopping.checkout', 'dev.ucp.shopping.catalog.search', 'dev.ucp.shopping.catalog.lookup'],
            $profile->capabilities['dev.ucp.shopping.fulfillment'][0]->extends,
        );
    }

    #[Test]
    public function fulfillmentStaysCheckoutOnlyIn20260408WhereTheSchemaHasNoCatalogParent(): void
    {
        $profile = $this->builder->build($this->config(fulfillmentOnCatalog: true), $this->pack(UcpProtocolVersion::V20260408));

        self::assertSame(['dev.ucp.shopping.checkout'], $profile->capabilities['dev.ucp.shopping.fulfillment'][0]->extends);
    }

    #[Test]
    public function theOptInLeavesOtherCapabilitiesAlone(): void
    {
        $profile = $this->builder->build($this->config(fulfillmentOnCatalog: true), $this->pack(UcpProtocolVersion::V20260825));

        self::assertSame([], $profile->capabilities['dev.ucp.shopping.checkout'][0]->extends);
    }

    #[Test]
    public function capabilitiesAreListedByNameWhateverOrderTheModulesDeclareThem(): void
    {
        $this->capabilityIds = ['dev.ucp.shopping.fulfillment', 'dev.ucp.shopping.checkout'];

        $profile = $this->builder->build($this->config(), $this->pack(UcpProtocolVersion::V20260825));

        self::assertSame(['dev.ucp.shopping.checkout', 'dev.ucp.shopping.fulfillment'], array_keys($profile->capabilities));
    }

    #[Test]
    public function aConfiguredModulePublishesItsConfigForTheProfileItIsAskedFor(): void
    {
        $asked = [];
        $module = $this->createMock(ConfiguredCapabilityModuleInterface::class);
        $module->method('capabilities')->willReturn(['dev.ucp.shopping.permalink']);
        $module->method('operations')->willReturn([]);
        $module->method('capabilityConfig')->willReturnCallback(static function (RequestContext $context) use (&$asked): array {
            $asked[] = $context->request->absoluteUri;

            return ['endpoint' => 'https://shop.example/permalink/' . $context->version()->value];
        });
        $builder = new DefaultProfileBuilder(new OperationRegistry([$module]));

        $primary = $builder->build($this->config(), $this->pack(UcpProtocolVersion::V20260825));
        $older = $builder->build($this->config(), $this->pack(UcpProtocolVersion::V20260408));

        self::assertEquals(new JsonObject(['endpoint' => 'https://shop.example/permalink/2026-08-25']), $primary->capabilities['dev.ucp.shopping.permalink'][0]->config);
        self::assertEquals(new JsonObject(['endpoint' => 'https://shop.example/permalink/2026-04-08']), $older->capabilities['dev.ucp.shopping.permalink'][0]->config);
        self::assertSame(['https://shop.example/.well-known/ucp', 'https://shop.example/.well-known/ucp/2026-04-08'], $asked);
    }

    #[Test]
    public function aModuleWithoutConfigPublishesNone(): void
    {
        $profile = $this->builder->build($this->config(), $this->pack(UcpProtocolVersion::V20260825));

        self::assertNull($profile->capabilities['dev.ucp.shopping.checkout'][0]->config);
    }

    #[Test]
    public function theNegotiationProfileCarriesTheCapabilitiesWithoutAskingHandlersOrConfiguredModules(): void
    {
        $module = $this->createMock(ConfiguredCapabilityModuleInterface::class);
        $module->method('capabilities')->willReturn(['dev.ucp.shopping.permalink']);
        $module->method('operations')->willReturn([]);
        $module->expects(self::never())->method('capabilityConfig');
        $handler = $this->createMock(PaymentHandlerInterface::class);
        $handler->expects(self::never())->method('descriptor');
        $builder = new DefaultProfileBuilder(new OperationRegistry([$module]), [$handler]);

        $profile = $builder->negotiationProfile($this->config(), $this->pack(UcpProtocolVersion::V20260408));

        self::assertSame('2026-04-08', $profile->version);
        self::assertEquals(['dev.ucp.shopping.permalink' => [new ProfileEntity('dev.ucp.shopping.permalink', '2026-04-08', null, 'https://ucp.dev/2026-04-08/specification/permalink', 'https://ucp.dev/2026-04-08/schemas/shopping/permalink.json')]], $profile->capabilities);
        self::assertSame([], $profile->services);
        self::assertSame([], $profile->paymentHandlers);
    }

    /**
     * @param array<string, string> $externalSupportedVersions
     */
    private function config(array $externalSupportedVersions = [], bool $fulfillmentOnCatalog = false): RuntimeConfig
    {
        return RuntimeConfig::builder('https://shop.example')
            ->withProtocol(new ProtocolConfig(
                'https://shop.example',
                UcpProtocolVersion::V20260825,
                [UcpProtocolVersion::V20260825, UcpProtocolVersion::V20260408],
                externalSupportedVersions: $externalSupportedVersions,
                fulfillmentOnCatalog: $fulfillmentOnCatalog,
            ))
            ->withTransport(new TransportConfig([Transport::Rest, Transport::A2a, Transport::Embedded]))
            ->build();
    }

    private function pack(UcpProtocolVersion $version): ProtocolPackInterface
    {
        $pack = $this->createMock(ProtocolPackInterface::class);
        $pack->method('version')->willReturn($version);
        $pack->method('spec')->willReturn($version === UcpProtocolVersion::V20260825 ? SpecMetadata20260825::create() : SpecMetadata20260408::create());
        $pack->method('mapCapabilityName')->willReturnCallback(static fn (UcpCapability $capability): string => $capability->value);

        return $pack;
    }
}
