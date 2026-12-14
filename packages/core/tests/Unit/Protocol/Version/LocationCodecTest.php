<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Protocol\Version;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Domain\Capability\GeoPoint;
use Ucp\Sdk\Domain\Capability\Location;
use Ucp\Sdk\Domain\Capability\LocationLookupRequest;
use Ucp\Sdk\Domain\Capability\LocationLookupResult;
use Ucp\Sdk\Domain\Capability\LocationMatch;
use Ucp\Sdk\Domain\Capability\LocationPage;
use Ucp\Sdk\Domain\Capability\LocationSearchRequest;
use Ucp\Sdk\Domain\Capability\LocationSearchResult;
use Ucp\Sdk\Domain\Common\Context;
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
        self::assertSame(['point' => ['latitude' => 1.0, 'longitude' => 2.0]], $request->serves);
        self::assertSame(['amenities' => ['dev.ucp.amenity.wi_fi']], $request->filters);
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
        self::assertSame([], $request->filters);
        self::assertNull($request->cursor);
        self::assertNull($request->limit);
    }

    #[Test]
    public function itDecodesALookupRequestKeepingTheIdentifiersExactlyAsSupplied(): void
    {
        $request = $this->codec->decode($this->lookup, ['ids' => ['Store-1', 'store-1'], 'filters' => []]);

        self::assertInstanceOf(LocationLookupRequest::class, $request);
        self::assertSame(['Store-1', 'store-1'], $request->ids);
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
    public function extensionMembersPassThroughButNeverOverrideProtocolMembers(): void
    {
        $location = new Location('s1', 'Store', extensions: ['com.example.note' => 'x', 'name' => 'spoofed']);

        $body = $this->codec->encode($this->search, new LocationSearchResult([$location]));

        self::assertSame('x', WireJson::at($body, 'locations', 0, 'com.example.note'));
        self::assertSame('Store', WireJson::at($body, 'locations', 0, 'name'));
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
            ['street_address' => 'Unter den Linden 1', 'address_locality' => 'Berlin', 'address_country' => 'DE', 'postal_code' => '10117'],
            new GeoPoint(52.517, 13.389),
            ['dev.ucp.amenity.wi_fi' => 'Wi-Fi'],
            [['day' => 'monday', 'opens' => '09:00', 'closes' => '17:00']],
            [['valid_from' => '2026-12-25', 'valid_through' => '2026-12-25']],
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
