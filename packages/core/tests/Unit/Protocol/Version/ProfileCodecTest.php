<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Protocol\Version;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Config\ProtocolConfig;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Config\TransportConfig;
use Ucp\Sdk\Domain\Profile\BusinessProfile;
use Ucp\Sdk\Domain\Profile\ProfileEntity;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpCapability;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Internal\Json;
use Ucp\Sdk\Internal\Profile\CapabilityCatalog;
use Ucp\Sdk\Internal\Profile\DefaultProfileBuilder;
use Ucp\Sdk\Internal\Profile\ProfileDocumentCodec;
use Ucp\Sdk\Kernel\Operation\CapabilityModuleInterface;
use Ucp\Sdk\Kernel\Operation\OperationRegistry;
use Ucp\Sdk\Module\LocationModule;
use Ucp\Sdk\Protocol\ProfileWireCodecInterface;
use Ucp\Sdk\Protocol\ProtocolPackInterface;
use Ucp\Sdk\Protocol\Version\V20260408\ProfileCodec as ProfileCodec20260408;
use Ucp\Sdk\Protocol\Version\V20260408\SpecMetadata as SpecMetadata20260408;
use Ucp\Sdk\Protocol\Version\V20260825\ProfileCodec as ProfileCodec20260825;
use Ucp\Sdk\Protocol\Version\V20260825\SpecMetadata as SpecMetadata20260825;
use Ucp\Sdk\Provider\LocationProviderInterface;
use Ucp\Sdk\Tests\Support\PinnedSchema;

#[CoversClass(ProfileCodec20260825::class)]
#[CoversClass(ProfileCodec20260408::class)]
#[CoversClass(SpecMetadata20260825::class)]
#[CoversClass(SpecMetadata20260408::class)]
#[CoversClass(ProfileDocumentCodec::class)]
#[CoversClass(DefaultProfileBuilder::class)]
#[CoversClass(CapabilityCatalog::class)]
#[CoversClass(BusinessProfile::class)]
#[CoversClass(ProfileEntity::class)]
final class ProfileCodecTest extends TestCase
{
    private const BUSINESS_SCHEMA = [
        '2026-08-25' => 'profile.json#/$defs/business_schema',
        '2026-04-08' => 'discovery/profile.json#/$defs/business_profile',
    ];

    private const PLATFORM_SCHEMA = [
        '2026-08-25' => 'profile.json#/$defs/platform_schema',
        '2026-04-08' => 'discovery/profile.json#/$defs/platform_profile',
    ];

    #[Test]
    #[DataProvider('versions')]
    public function aBuiltBusinessProfileValidatesAgainstThePinnedBusinessSchema(UcpProtocolVersion $version): void
    {
        $config = RuntimeConfig::builder('https://shop.example')
            ->withTransport(new TransportConfig([Transport::Rest, Transport::A2a, Transport::Mcp, Transport::Embedded], ['mcp' => 'https://shop.example/mcp']))
            ->build();

        $profile = $this->builder()->build($config, $this->pack($version));
        $json = Json::encode($this->codec($version)->encode($profile));

        self::assertSame([], PinnedSchema::violations($version->value, self::BUSINESS_SCHEMA[$version->value], $json));
    }

    #[Test]
    public function aProfileThatServesLocationPublishesTheCommonServiceAndValidatesAgainstThePinnedBusinessSchema(): void
    {
        $config = RuntimeConfig::builder('https://shop.example')
            ->withTransport(new TransportConfig([Transport::Rest, Transport::A2a, Transport::Mcp, Transport::Embedded], ['mcp' => 'https://shop.example/mcp']))
            ->build();
        $builder = new DefaultProfileBuilder(new OperationRegistry([new LocationModule($this->createMock(LocationProviderInterface::class))]));

        $profile = $builder->build($config, $this->pack(UcpProtocolVersion::V20260825));
        $json = Json::encode($this->codec(UcpProtocolVersion::V20260825)->encode($profile));
        /** @var array{ucp: array{services: array<string, list<array<string, string>>>}} $wire */
        $wire = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

        self::assertSame(
            [
                ['rest', 'https://ucp.dev/2026-08-25/services/common/rest.openapi.json', 'https://shop.example/ucp/v1'],
                ['mcp', 'https://ucp.dev/2026-08-25/services/common/mcp.openrpc.json', 'https://shop.example/mcp'],
            ],
            array_map(
                static fn (array $service): array => [$service['transport'], $service['schema'], $service['endpoint']],
                $wire['ucp']['services']['dev.ucp.common'],
            ),
        );
        self::assertSame([], PinnedSchema::violations('2026-08-25', self::BUSINESS_SCHEMA['2026-08-25'], $json));
    }

    #[Test]
    public function the20260408ProfileHasNoCommonServiceBecauseThatTreeHasNoLocationCapabilities(): void
    {
        $config = RuntimeConfig::builder('https://shop.example')->build();
        $builder = new DefaultProfileBuilder(new OperationRegistry([new LocationModule($this->createMock(LocationProviderInterface::class))]));

        $profile = $builder->build($config, $this->pack(UcpProtocolVersion::V20260408));

        self::assertSame(['dev.ucp.shopping'], array_keys($profile->services));
    }

    #[Test]
    #[DataProvider('versions')]
    public function aBuiltProfileNamesEachCapabilityWithItsSpecAndSchemaUrls(UcpProtocolVersion $version): void
    {
        $profile = $this->builder()->build(RuntimeConfig::builder('https://shop.example')->build(), $this->pack($version));

        $fulfillment = $profile->capabilities['dev.ucp.shopping.fulfillment'][0];

        self::assertSame($version->value, $fulfillment->version);
        self::assertSame(sprintf('https://ucp.dev/%s/schemas/shopping/fulfillment.json', $version->value), $fulfillment->schema);
        self::assertContains('dev.ucp.shopping.checkout', $fulfillment->extends);
    }

    #[Test]
    public function thePrimaryProfileCarriesSupportedVersionsAndTheLeafProfileDoesNot(): void
    {
        $config = RuntimeConfig::builder('https://shop.example')
            ->withProtocol(new ProtocolConfig('https://shop.example', UcpProtocolVersion::V20260825, [UcpProtocolVersion::V20260825, UcpProtocolVersion::V20260408]))
            ->build();

        $primary = $this->builder()->build($config, $this->pack(UcpProtocolVersion::V20260825));
        $leaf = $this->builder()->build($config, $this->pack(UcpProtocolVersion::V20260408));

        self::assertSame(['2026-04-08' => 'https://shop.example/.well-known/ucp/2026-04-08'], $primary->supportedVersions);
        self::assertSame([], $leaf->supportedVersions);
        self::assertSame('https://shop.example/ucp/2026-04-08/v1', $leaf->services['dev.ucp.shopping'][0]->member('endpoint'));
        self::assertSame('https://shop.example/ucp/v1', $primary->services['dev.ucp.shopping'][0]->member('endpoint'));
    }

    #[Test]
    public function the2026082XProfileUsesKeysAndThe20260408ProfileUsesSigningKeys(): void
    {
        $key = \Ucp\Sdk\Domain\Security\PublicSigningKey::fromJwk($this->jwk());
        $keys = new \Ucp\Sdk\Domain\Security\AgentKeyDirectory('', [$key]);
        $config = RuntimeConfig::builder('https://shop.example')->build();

        $new = (new ProfileCodec20260825())->encode($this->builder()->build($config, $this->pack(UcpProtocolVersion::V20260825), $keys));
        $old = (new ProfileCodec20260408())->encode($this->builder()->build($config, $this->pack(UcpProtocolVersion::V20260408), $keys));

        self::assertArrayHasKey('keys', $new);
        self::assertArrayNotHasKey('signing_keys', $new);
        self::assertArrayHasKey('signing_keys', $old);
        self::assertArrayNotHasKey('keys', $old);
        self::assertSame([], PinnedSchema::violations('2026-08-25', self::BUSINESS_SCHEMA['2026-08-25'], Json::encode($new)));
        self::assertSame([], PinnedSchema::violations('2026-04-08', self::BUSINESS_SCHEMA['2026-04-08'], Json::encode($old)));
    }

    #[Test]
    #[DataProvider('platformFixtures')]
    public function theSpecsOwnPlatformProfileExampleIsValidAgainstThePinnedSchema(string $version, string $fixture): void
    {
        self::assertSame([], PinnedSchema::violations($version, self::PLATFORM_SCHEMA[$version], $this->fixture($fixture)));
    }

    #[Test]
    public function itParsesThe20260825PlatformProfileExampleOfTheSpec(): void
    {
        $document = json_decode($this->fixture('platform-2026-08-25.json'), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($document);

        $profile = $this->decoded((new ProfileCodec20260825())->decode($document));

        self::assertSame('2026-08-25', $profile->version);
        self::assertSame(['dev.ucp.shopping'], array_keys($profile->services));
        self::assertSame('rest', $profile->services['dev.ucp.shopping'][0]->member('transport'));
        self::assertSame(['dev.ucp.shopping.checkout', 'dev.ucp.shopping.fulfillment', 'dev.ucp.shopping.order', 'dev.ucp.common.identity_linking'], array_keys($profile->capabilities));
        self::assertSame(['dev.ucp.shopping.checkout'], $profile->capabilities['dev.ucp.shopping.fulfillment'][0]->extends);
        self::assertSame('https://platform.example.com/webhooks/ucp/orders', $profile->capabilities['dev.ucp.shopping.order'][0]->config?->jsonSerialize()->webhook_url ?? null);
        self::assertSame(['platform_2025'], array_map(static fn ($key): string => $key->kid, $profile->keys->keys));
    }

    #[Test]
    public function itParsesAPaymentHandlerThatCarriesOnlyIdVersionSpecAndSchema(): void
    {
        $document = json_decode($this->fixture('platform-2026-08-25.json'), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($document);

        $profile = $this->decoded((new ProfileCodec20260825())->decode($document));
        $gpay = $profile->paymentHandlers['com.google.pay'][0];

        self::assertSame('gpay_1234', $gpay->id);
        self::assertSame('2024-12-03', $gpay->version);
        self::assertSame('https://developers.google.com/merchant/ucp/guides/gpay-payment-handler', $gpay->spec);
        self::assertSame('https://pay.google.com/gp/p/ucp/2026-01-11/schemas/gpay_config.json', $gpay->schema);
        self::assertNull($gpay->config);
        self::assertSame([], $gpay->extends);
        self::assertSame(['version' => '2024-12-03', 'id' => 'gpay_1234', 'spec' => $gpay->spec, 'schema' => $gpay->schema], $gpay->toArray());
        $instruments = $profile->paymentHandlers['dev.shopify.shop_pay'][0]->member('available_instruments');
        self::assertIsArray($instruments);
        self::assertSame(['shop_pay'], array_column($instruments, 'type'));
    }

    #[Test]
    public function itParsesThe20260408PlatformProfileExampleAndReadsItsSigningKeys(): void
    {
        $document = json_decode($this->fixture('platform-2026-04-08.json'), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($document);

        $profile = $this->decoded((new ProfileCodec20260408())->decode($document));

        self::assertSame('2026-04-08', $profile->version);
        self::assertSame(['platform_2025'], array_map(static fn ($key): string => $key->kid, $profile->keys->keys));
        self::assertCount(4, $profile->capabilities);
    }

    #[Test]
    public function itExcludesACapabilityWhoseSchemaDoesNotBelongToItsNamespaceAndKeepsTheRest(): void
    {
        $document = $this->minimalDocument('2026-08-25', [
            'dev.ucp.shopping.checkout' => [['version' => '2026-08-25', 'schema' => 'https://ucp.dev/2026-08-25/schemas/shopping/checkout.json']],
            'dev.ucp.shopping.forged' => [['version' => '2026-08-25', 'schema' => 'https://evil.example/schemas/forged.json']],
        ]);

        $profile = $this->decoded((new ProfileCodec20260825())->decode($document));

        self::assertSame(['dev.ucp.shopping.checkout'], array_keys($profile->capabilities));
    }

    #[Test]
    public function the20260408BindingAlsoChecksTheSpecOrigin(): void
    {
        $document = $this->minimalDocument('2026-04-08', [
            'dev.ucp.shopping.checkout' => [['version' => '2026-04-08', 'spec' => 'https://ucp.dev/2026-04-08/specification/checkout', 'schema' => 'https://ucp.dev/2026-04-08/schemas/shopping/checkout.json']],
            'dev.ucp.shopping.order' => [['version' => '2026-04-08', 'spec' => 'https://evil.example/order', 'schema' => 'https://ucp.dev/2026-04-08/schemas/shopping/order.json']],
        ]);

        $profile = $this->decoded((new ProfileCodec20260408())->decode($document));

        self::assertSame(['dev.ucp.shopping.checkout'], array_keys($profile->capabilities));
    }

    #[Test]
    public function the20260825BindingDoesNotLookAtTheSpecOrigin(): void
    {
        $document = $this->minimalDocument('2026-08-25', [
            'dev.ucp.shopping.order' => [['version' => '2026-08-25', 'spec' => 'https://elsewhere.example/order', 'schema' => 'https://ucp.dev/2026-08-25/schemas/shopping/order.json']],
        ]);

        $profile = $this->decoded((new ProfileCodec20260825())->decode($document));

        self::assertSame(['dev.ucp.shopping.order'], array_keys($profile->capabilities));
    }

    #[Test]
    public function itSkipsAnEntryWithoutAUsableVersion(): void
    {
        $document = $this->minimalDocument('2026-08-25', [
            'dev.ucp.shopping.checkout' => [['version' => 'latest'], ['spec' => 'https://ucp.dev/x']],
        ]);

        $profile = $this->decoded((new ProfileCodec20260825())->decode($document));

        self::assertSame([], $profile->capabilities);
    }

    #[Test]
    public function itRejectsAProfileWithoutAProtocolVersion(): void
    {
        try {
            (new ProfileCodec20260825())->decode(['ucp' => ['services' => []]]);
            self::fail('A profile without ucp.version must be malformed.');
        } catch (UcpProtocolException $exception) {
            self::assertSame(ProtocolErrorCode::ProfileMalformed, $exception->errorCode);
        }
    }

    #[Test]
    public function aSingleExtendsStringIsReadAsAList(): void
    {
        $document = $this->minimalDocument('2026-08-25', [
            'dev.ucp.shopping.fulfillment' => [['version' => '2026-08-25', 'extends' => 'dev.ucp.shopping.checkout']],
        ]);

        $profile = $this->decoded((new ProfileCodec20260825())->decode($document));

        self::assertSame(['dev.ucp.shopping.checkout'], $profile->capabilities['dev.ucp.shopping.fulfillment'][0]->extends);
    }

    /**
     * @return \Generator<string, array{string, string, bool}>
     */
    public static function namespaceBindings(): \Generator
    {
        yield 'exact match of the reversed host' => ['dev.ucp', 'https://ucp.dev/schemas/x.json', true];
        yield 'name below the reversed host' => ['dev.ucp.shopping.checkout', 'https://ucp.dev/schemas/shopping/checkout.json', true];
        yield 'host casing and a trailing dot are normalised' => ['com.example.pay', 'https://EXAMPLE.com./s.json', true];
        yield 'a label prefix is not a boundary' => ['dev.ucpx.shopping', 'https://ucp.dev/s.json', false];
        yield 'a different authority' => ['dev.ucp.shopping.checkout', 'https://example.com/s.json', false];
        yield 'plain http' => ['dev.ucp.shopping.checkout', 'http://ucp.dev/s.json', false];
        yield 'userinfo' => ['dev.ucp.shopping.checkout', 'https://user@ucp.dev/s.json', false];
        yield 'a single label host' => ['localhost', 'https://localhost/s.json', false];
        yield 'an IPv4 literal' => ['1.0.0.127', 'https://127.0.0.1/s.json', false];
        yield 'an unparsable url' => ['dev.ucp.shopping.checkout', 'not a url', false];
    }

    #[Test]
    #[DataProvider('namespaceBindings')]
    public function itBindsASchemaUrlToItsNamespaceAuthority(string $name, string $url, bool $valid): void
    {
        self::assertSame($valid, ProfileDocumentCodec::schemaBelongsToNamespace($name, $url));
    }

    #[Test]
    public function theSpecMetadataOfEachVersionRecordsItsWireDifferences(): void
    {
        $new = SpecMetadata20260825::create();
        $old = SpecMetadata20260408::create();

        self::assertSame('keys', $new->profileKeysField);
        self::assertSame('signing_keys', $old->profileKeysField);
        self::assertFalse($new->cartUpdateIncludesId);
        self::assertTrue($old->cartUpdateIncludesId);
        self::assertSame('dev.ucp.common.payment.', $new->paymentExtensionPrefix);
        self::assertSame('dev.ucp.shopping.', $old->paymentExtensionPrefix);
    }

    /**
     * @return \Generator<string, array{UcpProtocolVersion}>
     */
    public static function versions(): \Generator
    {
        yield '2026-08-25' => [UcpProtocolVersion::V20260825];
        yield '2026-04-08' => [UcpProtocolVersion::V20260408];
    }

    /**
     * @return \Generator<string, array{string, string}>
     */
    public static function platformFixtures(): \Generator
    {
        yield '2026-08-25' => ['2026-08-25', 'platform-2026-08-25.json'];
        yield '2026-04-08' => ['2026-04-08', 'platform-2026-04-08.json'];
    }

    private function builder(): DefaultProfileBuilder
    {
        $module = $this->createMock(CapabilityModuleInterface::class);
        $module->method('capabilities')->willReturn(['dev.ucp.shopping.checkout', 'dev.ucp.shopping.fulfillment']);
        $module->method('operations')->willReturn([]);

        return new DefaultProfileBuilder(new OperationRegistry([$module]));
    }

    private function pack(UcpProtocolVersion $version): ProtocolPackInterface
    {
        $pack = $this->createMock(ProtocolPackInterface::class);
        $pack->method('version')->willReturn($version);
        $pack->method('spec')->willReturn($version === UcpProtocolVersion::V20260825 ? SpecMetadata20260825::create() : SpecMetadata20260408::create());
        $pack->method('mapCapabilityName')->willReturnCallback(static fn (UcpCapability $capability): string => $capability->value);

        return $pack;
    }

    private function codec(UcpProtocolVersion $version): ProfileWireCodecInterface
    {
        return $version === UcpProtocolVersion::V20260825 ? new ProfileCodec20260825() : new ProfileCodec20260408();
    }

    private function decoded(object $profile): BusinessProfile
    {
        self::assertInstanceOf(BusinessProfile::class, $profile);

        return $profile;
    }

    private function fixture(string $name): string
    {
        return (string) file_get_contents(__DIR__ . '/../../../Fixtures/profile/' . $name);
    }

    /**
     * @param array<string, mixed> $capabilities
     *
     * @return array<string, mixed>
     */
    private function minimalDocument(string $version, array $capabilities): array
    {
        return ['ucp' => ['version' => $version, 'services' => [], 'capabilities' => $capabilities, 'payment_handlers' => []]];
    }

    /**
     * @return array<string, string>
     */
    private function jwk(): array
    {
        return ['kid' => 'k1', 'kty' => 'OKP', 'crv' => 'Ed25519', 'x' => '11qYAYKxCrfVS_7TyWQHOg7hcvPapiMlrwIaaPcHURo', 'use' => 'sig', 'alg' => 'EdDSA'];
    }
}
