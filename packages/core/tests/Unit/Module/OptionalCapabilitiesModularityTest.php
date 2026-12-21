<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Module;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Domain\Capability\Location;
use Ucp\Sdk\Domain\Capability\LocationLookupResult;
use Ucp\Sdk\Domain\Capability\LocationMatch;
use Ucp\Sdk\Domain\Capability\LocationSearchResult;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Kernel\Operation\OperationCall;
use Ucp\Sdk\Kernel\Operation\OperationRegistry;
use Ucp\Sdk\Kernel\Operation\UcpOperationBus;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Kernel\ResponseEnvelopeAssembler;
use Ucp\Sdk\Module\IdentityLinkingModule;
use Ucp\Sdk\Module\LocationModule;
use Ucp\Sdk\Module\LoyaltyModule;
use Ucp\Sdk\Module\PermalinkModule;
use Ucp\Sdk\Protocol\ProtocolPackInterface;
use Ucp\Sdk\Protocol\SchemaDirection;
use Ucp\Sdk\Protocol\SchemaReference;
use Ucp\Sdk\Protocol\Version\V20260825\LocationCodec;
use Ucp\Sdk\Provider\IdentityLinkingProviderInterface;
use Ucp\Sdk\Provider\LocationProviderInterface;
use Ucp\Sdk\Provider\LoyaltyProviderInterface;
use Ucp\Sdk\Provider\PermalinkProviderInterface;
use Ucp\Sdk\Service\SchemaValidatorInterface;
use Ucp\Sdk\Tests\Support\PinnedSchema;
use Ucp\Sdk\Tests\Support\WireJson;

/**
 * The four optional capabilities plug into the H02 kernel purely through the operation registry:
 * no kernel class names them and none is changed to host them.
 */
#[CoversClass(OperationRegistry::class)]
#[CoversClass(UcpOperationBus::class)]
#[CoversClass(LocationModule::class)]
#[CoversClass(LocationCodec::class)]
final class OptionalCapabilitiesModularityTest extends TestCase
{
    private OperationRegistry $registry;

    private UcpOperationBus $bus;

    private RequestContext $context;

    private LocationProviderInterface $locations;

    protected function setUp(): void
    {
        $this->locations = $this->createMock(LocationProviderInterface::class);
        $this->locations->method('search')->willReturn(new LocationSearchResult([new Location('s1', 'Store')]));
        $this->locations->method('lookup')->willReturn(new LocationLookupResult([new LocationMatch(new Location('s1', 'Store'), ['s1'])]));

        $this->registry = new OperationRegistry([
            new PermalinkModule($this->createMock(PermalinkProviderInterface::class)),
            new LocationModule($this->locations),
            new LoyaltyModule($this->createMock(LoyaltyProviderInterface::class)),
            new IdentityLinkingModule($this->createMock(IdentityLinkingProviderInterface::class)),
        ]);
        $this->bus = new UcpOperationBus($this->registry, $this->createMock(SchemaValidatorInterface::class), new ResponseEnvelopeAssembler());

        $codec = new LocationCodec();
        $pack = $this->createMock(ProtocolPackInterface::class);
        $pack->method('version')->willReturn(UcpProtocolVersion::V20260825);
        $pack->method('wireDecoder')->willReturn($codec);
        $pack->method('wireEncoder')->willReturn($codec);
        $pack->method('resolveOperationSchema')->willReturnCallback(static fn (string $operation, SchemaDirection $direction): SchemaReference => new SchemaReference('x.json', $direction, $operation));
        $this->context = new RequestContext(Transport::Rest, new HttpRequest('POST', 'https://shop.example/ucp/v1/locations/search'), RuntimeConfig::builder('https://shop.example')->build(), 'req-1', null, $pack);
    }

    #[Test]
    public function theRegistryAdvertisesEveryOptionalCapabilityFromTheModulesAlone(): void
    {
        $ids = $this->registry->capabilityIds();

        foreach (['dev.ucp.shopping.permalink', 'dev.ucp.common.location.search', 'dev.ucp.common.location.lookup', 'dev.ucp.common.loyalty', 'dev.ucp.common.identity_linking'] as $id) {
            self::assertContains($id, $ids);
        }
    }

    #[Test]
    public function onlyTheLocationModuleContributesRoutes(): void
    {
        self::assertSame(['search_locations', 'lookup_locations'], array_map(static fn ($d): string => $d->name, $this->registry->definitions()));
    }

    #[Test]
    public function aLocationSearchRunsThroughTheBusWithTheModulesOwnDecoderAndEncoder(): void
    {
        $result = $this->bus->execute(new OperationCall('search_locations', ['query' => 'berlin']), $this->context);

        self::assertSame(200, $result->httpStatus);
        self::assertSame('Store', WireJson::at($result->body, 'locations', 0, 'name'));
        self::assertSame('2026-08-25', WireJson::at($result->body, 'ucp', 'version'));
        self::assertSame([], PinnedSchema::violations('2026-08-25', 'common/location_search.json#/$defs/search_response', $this->payload($result->body)));
    }

    #[Test]
    public function aLocationLookupRunsThroughTheBusAndEchoesTheInputs(): void
    {
        $result = $this->bus->execute(new OperationCall('lookup_locations', ['ids' => ['s1']]), $this->context);

        self::assertSame([['id' => 's1']], WireJson::at($result->body, 'locations', 0, 'inputs'));
        self::assertSame([], PinnedSchema::violations('2026-08-25', 'common/location_lookup.json#/$defs/lookup_response', $this->payload($result->body)));
    }

    #[Test]
    public function theRegistryMatchesTheLocationRoutes(): void
    {
        $match = $this->registry->matchRoute('POST', '/locations/search');

        self::assertNotNull($match);
        self::assertSame('search_locations', $match['definition']->name);
    }

    /**
     * @param array<array-key, mixed> $body
     */
    private function payload(array $body): string
    {
        // The envelope's capability map comes from the mocked pack; the payload is what this test grades.
        return json_encode(['ucp' => ['version' => '2026-08-25', 'status' => 'success'], ...array_diff_key($body, ['ucp' => true])], \JSON_THROW_ON_ERROR);
    }
}
