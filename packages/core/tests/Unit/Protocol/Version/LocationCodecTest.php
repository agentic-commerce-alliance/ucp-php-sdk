<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Protocol\Version;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Domain\Capability\DailyHour;
use Ucp\Sdk\Domain\Capability\DayOfWeek;
use Ucp\Sdk\Domain\Capability\ExceptionHour;
use Ucp\Sdk\Domain\Capability\GeoPoint;
use Ucp\Sdk\Domain\Capability\Locality;
use Ucp\Sdk\Domain\Capability\Location;
use Ucp\Sdk\Domain\Capability\LocationFilter;
use Ucp\Sdk\Domain\Capability\LocationLookupRequest;
use Ucp\Sdk\Domain\Capability\LocationLookupResult;
use Ucp\Sdk\Domain\Capability\LocationMatch;
use Ucp\Sdk\Domain\Capability\LocationPage;
use Ucp\Sdk\Domain\Capability\LocationSearchRequest;
use Ucp\Sdk\Domain\Capability\LocationSearchResult;
use Ucp\Sdk\Domain\Capability\LocationServes;
use Ucp\Sdk\Domain\Common\Address;
use Ucp\Sdk\Domain\Common\Context;
use Ucp\Sdk\Domain\Common\Media;
use Ucp\Sdk\Domain\Common\Message;
use Ucp\Sdk\Domain\Common\MessageType;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Kernel\Operation\OperationDefinition;
use Ucp\Sdk\Module\LocationModule;
use Ucp\Sdk\Protocol\Version\V20260825\LocationCodec;
use Ucp\Sdk\Provider\LocationProviderInterface;
use Ucp\Sdk\Tests\Support\PinnedSchema;
use Ucp\Sdk\Tests\Support\WireJson;

#[CoversClass(LocationCodec::class)]
#[CoversClass(LocationModule::class)]
final class LocationCodecTest extends TestCase
{
    private const UCP = ['version' => '2026-08-25', 'status' => 'success'];

    private LocationCodec $codec;

    private OperationDefinition $search;

    private OperationDefinition $lookup;

    protected function setUp(): void
    {
        $this->codec = new LocationCodec();
        [$this->search, $this->lookup] = (new LocationModule($this->createMock(LocationProviderInterface::class)))->operations();
    }

    #[Test]
    public function itSupportsOnlyTheTwoLocationOperations(): void
    {
        self::assertTrue($this->codec->supports($this->search));
        self::assertTrue($this->codec->supports($this->lookup));
        self::assertFalse($this->codec->supports(new OperationDefinition('create_cart', 'dev.ucp.shopping.cart', 'POST', '/carts')));
    }

    #[Test]
    public function itDecodesASearchRequestWithEveryPredicate(): void
    {
        $request = $this->codec->decode($this->search, [
            'query' => 'pickup near me',
            'context' => ['address_country' => 'DE'],
            'signals' => ['dev.ucp.user_agent' => 'x'],
            'distance' => ['center' => ['latitude' => 52.5, 'longitude' => 13.4], 'max' => 5000],
            'serves' => ['point' => ['latitude' => 1.0, 'longitude' => 2.0]],
            'filters' => ['amenities' => ['dev.ucp.amenity.wi_fi']],
            'pagination' => ['cursor' => 'abc', 'limit' => 5],
        ]);

        self::assertInstanceOf(LocationSearchRequest::class, $request);
        self::assertSame('pickup near me', $request->query);
        self::assertEquals(new Context(addressCountry: 'DE'), $request->context);
        self::assertSame('x', $request->signals?->userAgent());
        self::assertNotNull($request->distance);
        self::assertSame(52.5, $request->distance->center->latitude);
        self::assertSame(5000.0, $request->distance->maxMeters);
        self::assertEquals(new LocationServes(new GeoPoint(1.0, 2.0)), $request->serves);
        self::assertEquals(new LocationFilter(amenities: ['dev.ucp.amenity.wi_fi']), $request->filters);
        self::assertSame('abc', $request->cursor);
        self::assertSame(5, $request->limit);
    }

    #[Test]
    public function itDecodesAnEmptySearchRequest(): void
    {
        $request = $this->codec->decode($this->search, []);

        self::assertInstanceOf(LocationSearchRequest::class, $request);
        self::assertNull($request->query);
        self::assertNull($request->distance);
        self::assertNull($request->serves);
        self::assertNull($request->filters);
        self::assertNull($request->cursor);
        self::assertNull($request->limit);
    }

    #[Test]
    public function itDecodesALookupRequestKeepingTheIdentifiersExactlyAsSupplied(): void
    {
        $request = $this->codec->decode($this->lookup, ['ids' => ['Store-1', 'store-1'], 'filters' => []]);

        self::assertInstanceOf(LocationLookupRequest::class, $request);
        self::assertSame(['Store-1', 'store-1'], $request->ids);
        self::assertEquals(new LocationFilter(), $request->filters);
    }

    #[Test]
    public function itDecodesServesGivenAsAnAreaWithItsOpenMembers(): void
    {
        $payload = ['ids' => ['s1'], 'serves' => ['address' => ['address_country' => 'DE', 'postal_code' => '10117', 'com.example.district' => 'Mitte']]];
        self::assertSame([], PinnedSchema::violations('2026-08-25', 'common/location_lookup.json#/$defs/lookup_request', $this->json($payload)));

        $request = $this->codec->decode($this->lookup, $payload);

        self::assertInstanceOf(LocationLookupRequest::class, $request);
        self::assertEquals(new LocationServes(address: new Locality('DE', null, '10117', ['com.example.district' => 'Mitte'])), $request->serves);
    }

    #[Test]
    public function itDecodesServesGivenAsAReverseDomainExtensionMember(): void
    {
        $payload = ['serves' => ['com.example.delivery_zone' => ['id' => 'north']]];
        self::assertSame([], PinnedSchema::violations('2026-08-25', 'common/location_search.json#/$defs/search_request', $this->json($payload)));

        $request = $this->codec->decode($this->search, $payload);

        self::assertInstanceOf(LocationSearchRequest::class, $request);
        self::assertEquals(new LocationServes(extensions: ['com.example.delivery_zone' => ['id' => 'north']]), $request->serves);
    }

    #[Test]
    public function itDecodesEveryNamedFilterAndKeepsTheRestAsExtensions(): void
    {
        $payload = ['filters' => [
            'hours' => ['open_at' => '2026-12-18T10:00:00+01:00'],
            'amenities' => ['dev.ucp.amenity.parking'],
            'items' => ['sku-1', 'sku-2'],
            'com.example.accessible' => true,
        ]];
        self::assertSame([], PinnedSchema::violations('2026-08-25', 'common/location_search.json#/$defs/search_request', $this->json($payload)));

        $request = $this->codec->decode($this->search, $payload);

        self::assertInstanceOf(LocationSearchRequest::class, $request);
        self::assertEquals(new LocationFilter('2026-12-18T10:00:00+01:00', ['dev.ucp.amenity.parking'], ['sku-1', 'sku-2'], ['com.example.accessible' => true]), $request->filters);
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>}>
     */
    public static function invalidRequests(): iterable
    {
        yield 'search query that is not a string' => ['search', ['query' => 5]];
        yield 'search limit below one' => ['search', ['pagination' => ['limit' => 0]]];
        yield 'search limit that is not an integer' => ['search', ['pagination' => ['limit' => '5']]];
        yield 'search cursor that is not a string' => ['search', ['pagination' => ['cursor' => 5]]];
        yield 'pagination that is a list' => ['search', ['pagination' => [1]]];
        yield 'filters that are a list' => ['search', ['filters' => ['a']]];
        yield 'distance without a center' => ['search', ['distance' => ['max' => 5]]];
        yield 'distance without a maximum' => ['search', ['distance' => ['center' => ['latitude' => 1, 'longitude' => 1]]]];
        yield 'distance with a non numeric latitude' => ['search', ['distance' => ['center' => ['latitude' => 'x', 'longitude' => 1], 'max' => 5]]];
        yield 'distance with an impossible latitude' => ['search', ['distance' => ['center' => ['latitude' => 91, 'longitude' => 1], 'max' => 5]]];
        yield 'distance that is not an object' => ['search', ['distance' => 5]];
        yield 'distance with a negative maximum' => ['search', ['distance' => ['center' => ['latitude' => 1, 'longitude' => 1], 'max' => -1]]];
        yield 'lookup without ids' => ['lookup', []];
        yield 'lookup with empty ids' => ['lookup', ['ids' => []]];
        yield 'lookup with a non string id' => ['lookup', ['ids' => ['a', 5]]];
        yield 'lookup with ids that are not a list' => ['lookup', ['ids' => 'a']];
        yield 'serves with a point and an address' => ['search', ['serves' => ['point' => ['latitude' => 1, 'longitude' => 1], 'address' => ['address_country' => 'DE']]]];
        yield 'serves without a member' => ['search', ['serves' => []]];
        yield 'serves with a point without a longitude' => ['search', ['serves' => ['point' => ['latitude' => 1]]]];
        yield 'serves with a point whose latitude is a string' => ['search', ['serves' => ['point' => ['latitude' => '1', 'longitude' => 1]]]];
        yield 'serves with an impossible latitude' => ['search', ['serves' => ['point' => ['latitude' => 91, 'longitude' => 1]]]];
        yield 'serves with an address that is a list' => ['search', ['serves' => ['address' => ['DE']]]];
        yield 'serves with an area without country, region or postal code' => ['lookup', ['ids' => ['s1'], 'serves' => ['address' => ['address_locality' => 'Berlin']]]];
        yield 'serves with a country that is not a string' => ['search', ['serves' => ['address' => ['address_country' => 49]]]];
        yield 'filters with hours without open_at' => ['search', ['filters' => ['hours' => []]]];
        yield 'filters with an amenity that is not a string' => ['search', ['filters' => ['amenities' => [5]]]];
        yield 'filters with items that are not a list' => ['lookup', ['ids' => ['s1'], 'filters' => ['items' => 'sku-1']]];
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[Test]
    #[DataProvider('invalidRequests')]
    public function itRefusesAMalformedRequestWithInvalidRequestAndTheOffendingPath(string $which, array $payload): void
    {
        try {
            $this->codec->decode($which === 'search' ? $this->search : $this->lookup, $payload);
            self::fail('Expected a protocol exception.');
        } catch (UcpProtocolException $e) {
            self::assertSame(ProtocolErrorCode::InvalidRequest, $e->errorCode);
            self::assertNotSame([], $e->details);
        }
    }

    #[Test]
    public function aSearchResponseValidatesAgainstThePinnedSchema(): void
    {
        $result = new LocationSearchResult(
            [$this->richLocation(), new Location('s2', 'Bare store')],
            new LocationPage(true, 'next', 12),
            [new Message(MessageType::Info, 'Showing stores within 25 km.', 'radius_applied')],
        );

        $body = $this->codec->encode($this->search, $result);

        self::assertSame([], PinnedSchema::violations('2026-08-25', 'common/location_search.json#/$defs/search_response', $this->json($body)));
        self::assertSame([['type' => 'info', 'code' => 'radius_applied', 'content' => 'Showing stores within 25 km.']], WireJson::at($body, 'messages'));
        self::assertSame('Berlin store', WireJson::at($body, 'locations', 0, 'name'));
        self::assertSame(['street_address' => 'Unter den Linden 1', 'address_locality' => 'Berlin', 'address_country' => 'DE', 'postal_code' => '10117'], WireJson::at($body, 'locations', 0, 'address'));
        self::assertSame([['day' => 'monday', 'opens' => '09:00', 'closes' => '17:00']], WireJson::at($body, 'locations', 0, 'hours'));
        self::assertSame(['description' => 'Wi-Fi'], WireJson::at($body, 'locations', 0, 'amenities', 'dev.ucp.amenity.wi_fi'));
        self::assertSame(['has_next_page' => true, 'cursor' => 'next', 'total_count' => 12], WireJson::at($body, 'pagination'));
    }

    #[Test]
    public function aSearchResponseWithoutPaginationOrMessagesOmitsThem(): void
    {
        $body = $this->codec->encode($this->search, new LocationSearchResult([new Location('s2', 'Bare store')]));

        self::assertArrayNotHasKey('pagination', $body);
        self::assertArrayNotHasKey('messages', $body);
        self::assertSame([], PinnedSchema::violations('2026-08-25', 'common/location_search.json#/$defs/search_response', $this->json($body)));
    }

    #[Test]
    public function aLookupResponseValidatesAgainstThePinnedSchemaAndCorrelatesEveryInput(): void
    {
        $result = new LocationLookupResult(
            [new LocationMatch($this->richLocation(), ['S-1', 'alias-1']), new LocationMatch(new Location('s2', 'Bare store'), ['s2'])],
            [new Message(MessageType::Warning, 'Only 2 ids were processed.', 'batch_limit_applied')],
        );

        $body = $this->codec->encode($this->lookup, $result);

        self::assertSame([], PinnedSchema::violations('2026-08-25', 'common/location_lookup.json#/$defs/lookup_response', $this->json($body)));
        self::assertSame([['type' => 'warning', 'code' => 'batch_limit_applied', 'content' => 'Only 2 ids were processed.']], WireJson::at($body, 'messages'));
        self::assertSame([['id' => 'S-1'], ['id' => 'alias-1']], WireJson::at($body, 'locations', 0, 'inputs'));
    }

    #[Test]
    public function theLocationSchemaRejectsALocationWithoutAName(): void
    {
        // Negative control: proves the golden assertions above can fail.
        $violations = PinnedSchema::violations('2026-08-25', 'common/location_search.json#/$defs/search_response', $this->json(['locations' => [['id' => 'a']]]));

        self::assertNotSame([], $violations);
    }

    #[Test]
    public function aLocationWithAnEmptyAddressWritesItAsAJsonObject(): void
    {
        $body = $this->codec->encode($this->search, new LocationSearchResult([new Location('s1', 'Store', new Address())]));

        self::assertStringContainsString('"address":{}', $this->json($body));
        self::assertSame([], PinnedSchema::violations('2026-08-25', 'common/location_search.json#/$defs/search_response', $this->json($body)));
    }

    #[Test]
    public function aLocationAddressCarriesItsCompany(): void
    {
        $body = $this->codec->encode($this->search, new LocationSearchResult([new Location('s1', 'Store', new Address(addressCountry: 'DE', company: 'Mug Co'))]));

        self::assertSame(['address_country' => 'DE', 'company' => 'Mug Co'], WireJson::at($body, 'locations', 0, 'address'));
        self::assertSame([], PinnedSchema::violations('2026-08-25', 'common/location_search.json#/$defs/search_response', $this->json($body)));
    }

    #[Test]
    public function exceptionHoursCarryTheirTimesAndTitleOnlyWhenSet(): void
    {
        $location = new Location('s1', 'Store', exceptionHours: [new ExceptionHour('2026-12-24', '2026-12-24', '10:00', '14:00', 'Christmas Eve'), new ExceptionHour('2026-12-25', '2026-12-26')], timezone: 'Europe/Berlin');

        $body = $this->codec->encode($this->search, new LocationSearchResult([$location]));

        self::assertSame([
            ['valid_from' => '2026-12-24', 'valid_through' => '2026-12-24', 'opens' => '10:00', 'closes' => '14:00', 'title' => 'Christmas Eve'],
            ['valid_from' => '2026-12-25', 'valid_through' => '2026-12-26'],
        ], WireJson::at($body, 'locations', 0, 'exception_hours'));
        self::assertSame([], PinnedSchema::violations('2026-08-25', 'common/location_search.json#/$defs/search_response', $this->json($body)));
    }

    #[Test]
    public function extensionMembersPassThroughButNeverOverrideProtocolMembers(): void
    {
        $location = new Location('s1', 'Store', extensions: ['com.example.note' => 'x', 'name' => 'spoofed']);

        $body = $this->codec->encode($this->search, new LocationSearchResult([$location]));

        self::assertSame('x', WireJson::at($body, 'locations', 0, 'com.example.note'));
        self::assertSame('Store', WireJson::at($body, 'locations', 0, 'name'));
    }

    #[Test]
    public function locationMediaIsWrittenInOrderAndReplacesAnExtensionOfTheSameName(): void
    {
        $location = new Location('s1', 'Store', extensions: ['media' => 'replaced'], media: [new Media('image', 'https://cdn.example/front.jpg', 'Front'), new Media('image', 'https://cdn.example/logo.png')]);

        $body = $this->codec->encode($this->search, new LocationSearchResult([$location]));

        self::assertSame([
            ['type' => 'image', 'url' => 'https://cdn.example/front.jpg', 'alt_text' => 'Front'],
            ['type' => 'image', 'url' => 'https://cdn.example/logo.png'],
        ], WireJson::at($body, 'locations', 0, 'media'));
        self::assertSame([], PinnedSchema::violations('2026-08-25', 'common/location_search.json#/$defs/search_response', $this->json($body)));
    }

    #[Test]
    public function itCannotEncodeAnUnrelatedResult(): void
    {
        $this->expectException(\LogicException::class);

        $this->codec->encode($this->search, new \stdClass());
    }

    private function richLocation(): Location
    {
        return new Location(
            's1',
            'Berlin store',
            new Address(streetAddress: 'Unter den Linden 1', addressLocality: 'Berlin', addressCountry: 'DE', postalCode: '10117'),
            new GeoPoint(52.517, 13.389),
            ['dev.ucp.amenity.wi_fi' => 'Wi-Fi'],
            [new DailyHour(DayOfWeek::Monday, '09:00', '17:00')],
            [new ExceptionHour('2026-12-25', '2026-12-25')],
            'Europe/Berlin',
        );
    }

    /**
     * @param array<array-key, mixed> $body
     */
    private function json(array $body): string
    {
        return json_encode(['ucp' => self::UCP, ...$body], \JSON_THROW_ON_ERROR);
    }
}
