<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Protocol;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Config\ProtocolConfig;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Config\SecurityConfig;
use Ucp\Sdk\Config\TransportConfig;
use Ucp\Sdk\Domain\Common\Item;
use Ucp\Sdk\Domain\Common\Measure;
use Ucp\Sdk\Domain\Common\Money;
use Ucp\Sdk\Domain\Common\Total;
use Ucp\Sdk\Domain\Common\TotalLine;
use Ucp\Sdk\Domain\Common\Unit;
use Ucp\Sdk\Domain\Common\UnitPrice;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Domain\Order\Order;
use Ucp\Sdk\Domain\Order\OrderAdjustment;
use Ucp\Sdk\Domain\Order\OrderLineItem;
use Ucp\Sdk\Domain\Order\OrderLineQuantity;
use Ucp\Sdk\Domain\Order\OrderQuantity;
use Ucp\Sdk\Enum\OrderAdjustmentStatus;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpCapability;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Internal\Json;
use Ucp\Sdk\Kernel\Operation\OperationDefinition;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Kernel\ResponseEnvelopeAssembler;
use Ucp\Sdk\Module\OrderModule;
use Ucp\Sdk\Protocol\ProtocolPackInterface;
use Ucp\Sdk\Protocol\Version\Shared\OrderDocumentEncoder;
use Ucp\Sdk\Protocol\Version\V20260408\OrderCodec as OrderCodec20260408;
use Ucp\Sdk\Protocol\Version\V20260825\OrderCodec as OrderCodec20260825;
use Ucp\Sdk\Protocol\WireEncoderInterface;
use Ucp\Sdk\Tests\Support\OrderFixtures;
use Ucp\Sdk\Tests\Support\PinnedSchema;
use Ucp\Sdk\Tests\Support\WireJson;

#[CoversClass(OrderCodec20260825::class)]
#[CoversClass(OrderCodec20260408::class)]
#[CoversClass(OrderDocumentEncoder::class)]
final class OrderCodecTest extends TestCase
{
    /**
     * @return iterable<string, array{UcpProtocolVersion, WireEncoderInterface}>
     */
    public static function codecs(): iterable
    {
        yield '2026-08-25' => [UcpProtocolVersion::V20260825, new OrderCodec20260825()];
        yield '2026-04-08' => [UcpProtocolVersion::V20260408, new OrderCodec20260408()];
    }

    #[Test]
    #[DataProvider('codecs')]
    public function theEnvelopedOrderValidatesAgainstThePinnedOrderSchema(UcpProtocolVersion $version, WireEncoderInterface $codec): void
    {
        $json = Json::encode($this->envelope($version, $codec, OrderFixtures::order()));

        self::assertSame([], PinnedSchema::violations($version->value, 'shopping/order.json', $json));
    }

    /**
     * The order from `shopping/order/index.md` at v2026-08-25, "Example: count-sold, measure-priced
     * settlement": three apples priced per pound, settled to the picked weight of 1.14 lb.
     */
    #[Test]
    public function aPriceSettledAgainstAMeasurementCarriesTheSettledMeasureAsTheSpecificationExampleDoes(): void
    {
        $json = Json::encode($this->envelope(UcpProtocolVersion::V20260825, new OrderCodec20260825(), $this->settledApples()));

        // Key order differs from the example, which JSON does not care about: assertEquals, not assertSame.
        self::assertEquals(
            ['id' => 'li_apples', 'quantity' => 0, 'measure' => ['value' => 114, 'scale' => 2, 'unit' => 'LBR', 'display_text' => 'lb']],
            WireJson::at(WireJson::object($json), 'adjustments', 0, 'line_items', 0),
        );
        self::assertSame([], PinnedSchema::violations('2026-08-25', 'shopping/order.json', $json));
    }

    #[Test]
    public function aSettledMeasureIsLeftOutOn20260408WhichHasNoSuchField(): void
    {
        $json = Json::encode($this->envelope(UcpProtocolVersion::V20260408, new OrderCodec20260408(), $this->settledApples()));

        self::assertSame(['id' => 'li_apples', 'quantity' => 0], WireJson::at(WireJson::object($json), 'adjustments', 0, 'line_items', 0));
        self::assertSame([], PinnedSchema::violations('2026-04-08', 'shopping/order.json', $json));
    }

    #[Test]
    #[DataProvider('codecs')]
    public function theExpectationDestinationIsWrittenAsAPostalAddress(UcpProtocolVersion $version, WireEncoderInterface $codec): void
    {
        $wire = WireJson::object(Json::encode($this->envelope($version, $codec, OrderFixtures::order())));

        self::assertSame(
            ['street_address' => '1 Main St', 'address_locality' => 'Springfield', 'address_country' => 'US', 'postal_code' => '12345'],
            WireJson::at($wire, 'fulfillment', 'expectations', 0, 'destination'),
        );
    }

    #[Test]
    #[DataProvider('codecs')]
    public function theLineStatusAndQuantityComeFromTheOrderNotFromConstants(UcpProtocolVersion $version, WireEncoderInterface $codec): void
    {
        $wire = WireJson::object(Json::encode($this->envelope($version, $codec, OrderFixtures::order())));

        self::assertSame(['original' => 3, 'total' => 3, 'fulfilled' => 1], WireJson::at($wire, 'line_items', 0, 'quantity'));
        self::assertSame('partial', WireJson::at($wire, 'line_items', 0, 'status'));
        self::assertSame(['total' => 1, 'fulfilled' => 0], WireJson::at($wire, 'line_items', 1, 'quantity'));
        self::assertSame('processing', WireJson::at($wire, 'line_items', 1, 'status'));
        self::assertSame('li_1', WireJson::at($wire, 'line_items', 1, 'parent_id'));
    }

    #[Test]
    #[DataProvider('codecs')]
    public function theHumanReadableDescriptionsReachTheWire(UcpProtocolVersion $version, WireEncoderInterface $codec): void
    {
        $wire = WireJson::object(Json::encode($this->envelope($version, $codec, OrderFixtures::order())));

        self::assertSame('Arrives in 5-8 business days', WireJson::at($wire, 'fulfillment', 'expectations', 0, 'description'));
        self::assertSame('Out for delivery', WireJson::at($wire, 'fulfillment', 'events', 0, 'description'));
        self::assertSame('Defective item', WireJson::at($wire, 'adjustments', 0, 'description'));
    }

    #[Test]
    #[DataProvider('codecs')]
    public function aMessageIsEncodedLikeEveryOtherBusinessOutcomeMessage(UcpProtocolVersion $version, WireEncoderInterface $codec): void
    {
        $wire = WireJson::object(Json::encode($this->envelope($version, $codec, OrderFixtures::order())));

        self::assertSame(['type' => 'info', 'code' => 'shipped_in_parts', 'content' => 'Shipping in two parts.'], WireJson::at($wire, 'messages', 0));
    }

    #[Test]
    #[DataProvider('codecs')]
    public function theEnvelopeIsTheOnlyHolderOfTheUcpKey(UcpProtocolVersion $version, WireEncoderInterface $codec): void
    {
        $body = $codec->encode(OrderModule::getOrderDefinition(), OrderFixtures::order());

        self::assertArrayNotHasKey('ucp', $body);
        self::assertSame($version->value, WireJson::at($this->envelope($version, $codec, OrderFixtures::order()), 'ucp', 'version'));
    }

    #[Test]
    public function version20260825CarriesPoliciesAndTheQuantityUnitThatVersion20260408LacksOnTheOrder(): void
    {
        $definition = OrderModule::getOrderDefinition();
        $modern = WireJson::object(Json::encode((new OrderCodec20260825())->encode($definition, OrderFixtures::order())));
        $legacy = WireJson::object(Json::encode((new OrderCodec20260408())->encode($definition, OrderFixtures::order())));

        self::assertTrue(WireJson::has($modern, 'policies', 0, 'type'));
        self::assertSame(['unit' => 'C62', 'scale' => 0, 'display_text' => 'each', 'increment' => 1], WireJson::at($modern, 'line_items', 0, 'item', 'quantity_unit'));
        self::assertFalse(WireJson::has($legacy, 'policies'));
        self::assertFalse(WireJson::has($legacy, 'line_items', 0, 'item', 'quantity_unit'));
    }

    #[Test]
    #[DataProvider('codecs')]
    public function aTotalCarriesItsItemisedLinesAfterItsOwnMembers(UcpProtocolVersion $version, WireEncoderInterface $codec): void
    {
        $tax = new Total('tax', 1300, 'Tax', [new TotalLine('VAT 19%', 1000), new TotalLine('Eco fee VAT', 300)]);
        $order = new Order('o1', 'c1', 'https://shop.example/o1', 'EUR', [], [new Total('subtotal', 7000), $tax, new Total('total', 8300)]);

        $envelope = $this->envelope($version, $codec, $order);

        self::assertSame(
            '{"type":"tax","amount":1300,"display_text":"Tax","lines":[{"display_text":"VAT 19%","amount":1000},{"display_text":"Eco fee VAT","amount":300}]}',
            Json::encode(WireJson::at(WireJson::object(Json::encode($envelope)), 'totals', 1)),
        );
        self::assertSame([], PinnedSchema::violations($version->value, 'shopping/order.json', Json::encode($envelope)));
    }

    #[Test]
    #[DataProvider('codecs')]
    public function itRefusesToWriteAnOrderItemWithoutTitleOrPrice(UcpProtocolVersion $version, WireEncoderInterface $codec): void
    {
        $line = new OrderLineItem('li_1', new Item('sku_1'), new OrderQuantity(null, 1, 0), [new Total('total', 0)]);
        $order = new Order('o1', 'c1', 'https://shop.example/o1', 'EUR', [$line], [new Total('subtotal', 0), new Total('total', 0)]);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Order item "sku_1" needs a title and a price.');

        $codec->encode(OrderModule::getOrderDefinition(), $order);
    }

    #[Test]
    #[DataProvider('codecs')]
    public function itOmitsOptionalMembersThatAreEmpty(UcpProtocolVersion $version, WireEncoderInterface $codec): void
    {
        $bare = new Order('o1', 'c1', 'https://shop.example/o1', 'EUR', [], []);

        $body = $codec->encode(OrderModule::getOrderDefinition(), $bare);

        self::assertSame([], array_values(array_intersect(['label', 'adjustments', 'policies', 'messages', 'attribution'], array_keys($body))));
        self::assertSame(['expectations' => [], 'events' => []], $body['fulfillment']);
    }

    #[Test]
    #[DataProvider('codecs')]
    public function itSupportsOnlyTheGetOrderOperation(UcpProtocolVersion $version, WireEncoderInterface $codec): void
    {
        self::assertTrue($codec->supports(OrderModule::getOrderDefinition()));
        self::assertFalse($codec->supports(new OperationDefinition('create_cart', UcpCapability::Cart->value, 'POST', '/carts')));
    }

    #[Test]
    #[DataProvider('codecs')]
    public function itRefusesAResultThatIsNotAnOrder(UcpProtocolVersion $version, WireEncoderInterface $codec): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('encodes an ' . Order::class);

        $codec->encode(OrderModule::getOrderDefinition(), new \stdClass());
    }

    #[Test]
    #[DataProvider('codecs')]
    public function theSchemaStillRejectsAnOrderWithAWrongLineStatusSoTheValidationIsMeaningful(UcpProtocolVersion $version, WireEncoderInterface $codec): void
    {
        $document = $this->envelope($version, $codec, OrderFixtures::order());
        $wire = WireJson::object(Json::encode($document));
        $lines = WireJson::at($wire, 'line_items');
        self::assertIsArray($lines);
        $first = $lines[0];
        self::assertIsArray($first);
        $first['status'] = 'shipped';
        $wire['line_items'] = [$first];

        self::assertNotSame([], PinnedSchema::violations($version->value, 'shopping/order.json', Json::encode($wire)));
    }

    #[Test]
    #[DataProvider('codecs')]
    public function anOrderItemKeepsTheListPriceItWasBoughtAgainst(UcpProtocolVersion $version, WireEncoderInterface $codec): void
    {
        $line = new OrderLineItem('li_1', new Item('sku_1', 'Mug', 1250, listPrice: 1500), new OrderQuantity(1, 1, 0), [new Total('subtotal', 1250), new Total('total', 1250)]);
        $order = new Order('o1', 'c1', 'https://shop.example/o1', 'EUR', [$line], [new Total('subtotal', 1250), new Total('total', 1250)]);

        $json = Json::encode($this->envelope($version, $codec, $order));

        self::assertSame(1500, WireJson::at(WireJson::object($json), 'line_items', 0, 'item', 'list_price'));
        self::assertSame([], PinnedSchema::violations($version->value, 'shopping/order.json', $json));
    }

    private function settledApples(): Order
    {
        $pound = new Unit('LBR', 'lb');

        return new Order(
            'order_apples_1',
            'chk_apples_1',
            'https://business.example.com/orders/apples1',
            'USD',
            [new OrderLineItem(
                'li_apples',
                new Item('var_apple', 'Honeycrisp Apple', 80, unitPrice: new UnitPrice(new Money(200, 'USD'), new Measure(new Unit('LBR', 'lb', 2), 40), new Measure($pound, 1))),
                new OrderQuantity(3, 3, 3),
                [new Total('subtotal', 240), new Total('total', 240)],
            )],
            [new Total('subtotal', 240), new Total('total', 240)],
            adjustments: [new OrderAdjustment(
                'adj_1',
                'price_adjustment',
                '2026-01-14T09:15:00Z',
                OrderAdjustmentStatus::Completed,
                [new OrderLineQuantity('li_apples', 0, new Measure(new Unit('LBR', 'lb', 2), 114))],
                [new Total('total', -12)],
                'Settled to actual picked weight of 1.14 lb',
            )],
        );
    }

    /**
     * @return array<array-key, mixed>
     */
    private function envelope(UcpProtocolVersion $version, WireEncoderInterface $codec, Order $order): array
    {
        $definition = OrderModule::getOrderDefinition();
        $pack = $this->createMock(ProtocolPackInterface::class);
        $pack->method('version')->willReturn($version);
        $pack->method('mapCapabilityName')->willReturn(UcpCapability::Order->value);
        $config = new RuntimeConfig(new ProtocolConfig('https://shop.example'), new SecurityConfig(), new TransportConfig([Transport::Rest]));
        $context = new RequestContext(Transport::Rest, new HttpRequest('GET', 'https://shop.example/ucp/v1/orders/o'), $config, 'req', $version, $pack, $definition->name);

        return (new ResponseEnvelopeAssembler())->assemble($definition, $codec->encode($definition, $order), $context);
    }
}
