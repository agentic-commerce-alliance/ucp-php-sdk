<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Module;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Config\ProtocolConfig;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Domain\Capability\LoyaltyEnrichmentRequest;
use Ucp\Sdk\Domain\Capability\LoyaltyMembership;
use Ucp\Sdk\Domain\Common\JsonObject;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Kernel\Operation\CapabilityModuleInterface;
use Ucp\Sdk\Kernel\Operation\OperationCall;
use Ucp\Sdk\Kernel\Operation\OperationDefinition;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Module\LoyaltyEnrichingModule;
use Ucp\Sdk\Module\LoyaltyModule;
use Ucp\Sdk\Protocol\ProtocolPackInterface;
use Ucp\Sdk\Protocol\Version\V20260825\LoyaltyCodec;
use Ucp\Sdk\Protocol\WireEncoderInterface;
use Ucp\Sdk\Provider\LoyaltyProviderInterface;
use Ucp\Sdk\Tests\Support\PinnedSchema;

#[CoversClass(LoyaltyModule::class)]
#[CoversClass(LoyaltyEnrichingModule::class)]
final class LoyaltyModuleTest extends TestCase
{
    private const CLAIM = 'com.example.club';

    private LoyaltyProviderInterface $provider;

    private LoyaltyModule $loyalty;

    private CapabilityModuleInterface $inner;

    private OperationDefinition $search;

    private OperationDefinition $other;

    /**
     * @var array<string, LoyaltyMembership>
     */
    private array $memberships;

    /**
     * @var list<string>
     */
    private array $enabledCapabilities = [];

    /**
     * @var object|array<array-key, mixed>
     */
    private object|array $innerResult = ['products' => []];

    protected function setUp(): void
    {
        $this->memberships = [self::CLAIM => new LoyaltyMembership('m1', 'Gold', false), 'com.example.other' => new LoyaltyMembership('m2', 'Other', true)];
        $this->provider = $this->createMock(LoyaltyProviderInterface::class);
        $this->provider->method('memberships')->willReturnCallback(fn (): array => $this->memberships);
        $this->loyalty = new LoyaltyModule($this->provider);

        $this->search = new OperationDefinition('search_catalog', 'dev.ucp.shopping.catalog.search', 'POST', '/catalog/search');
        $this->other = new OperationDefinition('search_locations', 'dev.ucp.common.location.search', 'POST', '/locations/search');
        $this->inner = $this->createMock(CapabilityModuleInterface::class);
        $this->inner->method('capabilities')->willReturn(['dev.ucp.shopping.catalog.search']);
        $this->inner->method('operations')->willReturn([$this->search, $this->other]);
        $this->inner->method('execute')->willReturnCallback(fn (): object|array => $this->innerResult);
    }

    #[Test]
    public function itAdvertisesTheCapabilityButOffersNoOperation(): void
    {
        self::assertSame(['dev.ucp.common.loyalty'], $this->loyalty->capabilities());
        self::assertSame([], $this->loyalty->operations());
    }

    #[Test]
    public function itRefusesToExecuteAnOperationItDoesNotHave(): void
    {
        $this->expectException(\LogicException::class);

        $this->loyalty->execute(new OperationCall('x'), [], $this->context());
    }

    #[Test]
    public function itAttachesOnlyTheMembershipsOfTheClaimsTheBuyerAsserted(): void
    {
        $body = $this->loyalty->enrich($this->callWithClaims([self::CLAIM]), ['products' => []], $this->context());

        self::assertSame(['products', 'loyalty'], array_keys($body));
        self::assertInstanceOf(JsonObject::class, $body['loyalty']);
        self::assertSame([self::CLAIM], array_keys($body['loyalty']->toArray()));
        self::assertSame([], PinnedSchema::violations('2026-08-25', 'common/loyalty.json#/$defs/loyalty', json_encode($body['loyalty'], \JSON_THROW_ON_ERROR)));
    }

    #[Test]
    public function itDoesNotConsultTheProviderWhenNoClaimWasAsserted(): void
    {
        $provider = $this->createMock(LoyaltyProviderInterface::class);
        $provider->expects(self::never())->method('memberships');

        $body = (new LoyaltyModule($provider))->enrich(new OperationCall('search_catalog'), ['products' => []], $this->context());

        self::assertSame(['products' => []], $body);
    }

    #[Test]
    public function itHandsTheProviderTheOperationTheClaimsAndTheBody(): void
    {
        $provider = $this->createMock(LoyaltyProviderInterface::class);
        $provider->expects(self::once())->method('memberships')
            ->with(self::callback(static fn (LoyaltyEnrichmentRequest $r): bool => $r->operation === 'search_catalog' && $r->claims === [self::CLAIM] && $r->response === ['products' => []]))
            ->willReturn([]);

        $body = (new LoyaltyModule($provider))->enrich($this->callWithClaims([self::CLAIM]), ['products' => []], $this->context());

        self::assertSame(['products' => []], $body);
    }

    #[Test]
    public function aVersionWithoutACodecIsEndpointNotFound(): void
    {
        $module = new LoyaltyModule($this->provider, [new LoyaltyCodec()]);

        try {
            $module->enrich($this->callWithClaims([self::CLAIM]), [], $this->context(UcpProtocolVersion::V20260408));
            self::fail('Expected a protocol exception.');
        } catch (UcpProtocolException $e) {
            self::assertSame(ProtocolErrorCode::EndpointNotFound, $e->errorCode);
        }
    }

    #[Test]
    public function theDecoratorExposesTheUnionOfCapabilitiesAndTheInnerOperations(): void
    {
        $decorator = new LoyaltyEnrichingModule($this->inner, $this->loyalty);

        self::assertSame(['dev.ucp.shopping.catalog.search', 'dev.ucp.common.loyalty'], $decorator->capabilities());
        self::assertSame([$this->search, $this->other], $decorator->operations());
    }

    #[Test]
    public function theDecoratorEnrichesAnArrayResultOfAnExtendedOperation(): void
    {
        $decorator = new LoyaltyEnrichingModule($this->inner, $this->loyalty);

        $result = $decorator->execute($this->callWithClaims([self::CLAIM]), [], $this->context());

        self::assertIsArray($result);
        self::assertArrayHasKey('loyalty', $result);
    }

    #[Test]
    public function theDecoratorEncodesAnObjectResultWithThePacksEncoderBeforeEnriching(): void
    {
        $this->innerResult = new \stdClass();
        $encoder = $this->createMock(WireEncoderInterface::class);
        $encoder->method('supports')->willReturn(true);
        $encoder->expects(self::once())->method('encode')->with($this->search, $this->innerResult)->willReturn(['products' => [['id' => 'p1']]]);

        $result = (new LoyaltyEnrichingModule($this->inner, $this->loyalty))->execute($this->callWithClaims([self::CLAIM]), [], $this->context(encoder: $encoder));

        self::assertIsArray($result);
        self::assertSame([['id' => 'p1']], $result['products']);
        self::assertArrayHasKey('loyalty', $result);
    }

    #[Test]
    public function theDecoratorLeavesAnObjectResultAloneWhenTheEncoderDoesNotSupportTheOperation(): void
    {
        $this->innerResult = new \stdClass();
        $encoder = $this->createMock(WireEncoderInterface::class);
        $encoder->method('supports')->willReturn(false);
        $encoder->expects(self::never())->method('encode');

        $result = (new LoyaltyEnrichingModule($this->inner, $this->loyalty))->execute($this->callWithClaims([self::CLAIM]), [], $this->context(encoder: $encoder));

        self::assertSame($this->innerResult, $result);
    }

    #[Test]
    public function theDecoratorLeavesOperationsOfOtherCapabilitiesUntouched(): void
    {
        $result = (new LoyaltyEnrichingModule($this->inner, $this->loyalty))->execute($this->callWithClaims([self::CLAIM], 'search_locations'), [], $this->context());

        self::assertSame(['products' => []], $result);
    }

    #[Test]
    public function theDecoratorLeavesAnUnknownOperationUntouched(): void
    {
        $result = (new LoyaltyEnrichingModule($this->inner, $this->loyalty))->execute($this->callWithClaims([self::CLAIM], 'nope'), [], $this->context());

        self::assertSame(['products' => []], $result);
    }

    #[Test]
    public function theDecoratorSkipsEnrichmentWhenTheBusinessDidNotEnableLoyalty(): void
    {
        $this->enabledCapabilities = ['dev.ucp.shopping.catalog.search'];

        $result = (new LoyaltyEnrichingModule($this->inner, $this->loyalty))->execute($this->callWithClaims([self::CLAIM]), [], $this->context());

        self::assertSame(['products' => []], $result);
    }

    #[Test]
    public function theDecoratorEnrichesWhenLoyaltyIsExplicitlyEnabled(): void
    {
        $this->enabledCapabilities = ['dev.ucp.common.loyalty'];

        $result = (new LoyaltyEnrichingModule($this->inner, $this->loyalty))->execute($this->callWithClaims([self::CLAIM]), [], $this->context());

        self::assertIsArray($result);
        self::assertArrayHasKey('loyalty', $result);
    }

    /**
     * @param list<string> $claims
     */
    private function callWithClaims(array $claims, string $operation = 'search_catalog'): OperationCall
    {
        return new OperationCall($operation, ['context' => ['eligibility' => $claims]]);
    }

    private function context(UcpProtocolVersion $version = UcpProtocolVersion::V20260825, ?WireEncoderInterface $encoder = null): RequestContext
    {
        $pack = $this->createMock(ProtocolPackInterface::class);
        $pack->method('version')->willReturn($version);
        if ($encoder !== null) {
            $pack->method('wireEncoder')->willReturn($encoder);
        }

        $config = RuntimeConfig::builder('https://shop.example')->withProtocol(new ProtocolConfig('https://shop.example', enabledCapabilities: $this->enabledCapabilities))->build();

        return new RequestContext(Transport::Rest, new HttpRequest('POST', 'https://shop.example/ucp/v1/catalog/search'), $config, 'req-1', null, $pack);
    }
}
