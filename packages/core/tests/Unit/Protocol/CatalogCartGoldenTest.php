<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Protocol;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Domain\Cart\AppliedDiscount;
use Ucp\Sdk\Domain\Cart\Cart;
use Ucp\Sdk\Domain\Cart\DiscountAllocation;
use Ucp\Sdk\Domain\Cart\Discounts;
use Ucp\Sdk\Domain\Catalog\Availability;
use Ucp\Sdk\Domain\Catalog\Barcode;
use Ucp\Sdk\Domain\Catalog\CatalogLookupResult;
use Ucp\Sdk\Domain\Catalog\CatalogSearchResult;
use Ucp\Sdk\Domain\Catalog\Category;
use Ucp\Sdk\Domain\Catalog\DetailOptionValue;
use Ucp\Sdk\Domain\Catalog\DetailProductOption;
use Ucp\Sdk\Domain\Catalog\OptionValue;
use Ucp\Sdk\Domain\Catalog\PaginationResponse;
use Ucp\Sdk\Domain\Catalog\Product;
use Ucp\Sdk\Domain\Catalog\ProductDetail;
use Ucp\Sdk\Domain\Catalog\ProductOption;
use Ucp\Sdk\Domain\Catalog\ProductVariant;
use Ucp\Sdk\Domain\Catalog\Rating;
use Ucp\Sdk\Domain\Catalog\SelectedOption;
use Ucp\Sdk\Domain\Catalog\Seller;
use Ucp\Sdk\Domain\Common\ActionInstance;
use Ucp\Sdk\Domain\Common\Actions;
use Ucp\Sdk\Domain\Common\Attribution;
use Ucp\Sdk\Domain\Common\Description;
use Ucp\Sdk\Domain\Common\Item;
use Ucp\Sdk\Domain\Common\LineItem;
use Ucp\Sdk\Domain\Common\Link;
use Ucp\Sdk\Domain\Common\Measure;
use Ucp\Sdk\Domain\Common\Media;
use Ucp\Sdk\Domain\Common\MediaPreview;
use Ucp\Sdk\Domain\Common\MediaSource;
use Ucp\Sdk\Domain\Common\Message;
use Ucp\Sdk\Domain\Common\MessageType;
use Ucp\Sdk\Domain\Common\Money;
use Ucp\Sdk\Domain\Common\Policy;
use Ucp\Sdk\Domain\Common\QuantityUnit;
use Ucp\Sdk\Domain\Common\Total;
use Ucp\Sdk\Domain\Common\Unit;
use Ucp\Sdk\Domain\Common\UnitPrice;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpCapability;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Kernel\Operation\OperationDefinition;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Kernel\ResponseEnvelopeAssembler;
use Ucp\Sdk\Module\CartModule;
use Ucp\Sdk\Module\CatalogModule;
use Ucp\Sdk\Protocol\ProtocolPackInterface;
use Ucp\Sdk\Protocol\Version\Shared\AbstractCartCodec;
use Ucp\Sdk\Protocol\Version\Shared\AbstractCatalogCodec;
use Ucp\Sdk\Protocol\Version\Shared\AbstractCommonCodec;
use Ucp\Sdk\Protocol\WireEncoderInterface;
use Ucp\Sdk\Provider\CartProviderInterface;
use Ucp\Sdk\Tests\Support\PinnedSchema;
use Ucp\Sdk\Tests\Support\WireJson;

/**
 * The encoders' output is validated against the pinned upstream schemas of both versions, never
 * against our own decoder.
 */
#[CoversClass(AbstractCartCodec::class)]
#[CoversClass(AbstractCatalogCodec::class)]
#[CoversClass(AbstractCommonCodec::class)]
#[CoversClass(\Ucp\Sdk\Protocol\Version\V20260825\CartCodec::class)]
#[CoversClass(\Ucp\Sdk\Protocol\Version\V20260825\CatalogCodec::class)]
#[CoversClass(\Ucp\Sdk\Protocol\Version\V20260825\CommonCodec::class)]
#[CoversClass(\Ucp\Sdk\Protocol\Version\V20260408\CartCodec::class)]
#[CoversClass(\Ucp\Sdk\Protocol\Version\V20260408\CatalogCodec::class)]
#[CoversClass(\Ucp\Sdk\Protocol\Version\V20260408\CommonCodec::class)]
final class CatalogCartGoldenTest extends TestCase
{
    /**
     * @return iterable<string, array{UcpProtocolVersion}>
     */
    public static function versions(): iterable
    {
        yield '2026-08-25' => [UcpProtocolVersion::V20260825];
        yield '2026-04-08' => [UcpProtocolVersion::V20260408];
    }

    #[Test]
    #[DataProvider('versions')]
    public function aCartWithDiscountsAndAttributionSatisfiesThePinnedCartSchema(UcpProtocolVersion $version): void
    {
        $cart = new Cart(
            'cart_1',
            [new LineItem('li_1', new Item('sku_1', 'Mug', 1250, listPrice: 1500), 2, [new Total('subtotal', 2500), new Total('total', 2250)])],
            'EUR',
            [new Total('subtotal', 2500), new Total('discount', -250, 'Spring', [new \Ucp\Sdk\Domain\Common\TotalLine('Spring', -250)]), new Total('total', 2250)],
            attribution: new Attribution(['utm_source' => 'newsletter', 'utm_campaign' => 'spring']),
            discounts: new Discounts(['SPRING10'], [new AppliedDiscount('Spring', 250, 'SPRING10', false, 'across', 1, false, null, [new DiscountAllocation('$.line_items[0]', 250)])]),
            messages: [new Message(MessageType::Info, 'Welcome back')],
            links: [new Link('privacy_policy', 'https://shop.example/privacy')],
            continueUrl: 'https://shop.example/cart/cart_1',
            expiresAt: new \DateTimeImmutable('2026-12-01T10:00:00+00:00'),
        );

        $json = $this->wire($version, $this->cartOperation('get_cart'), $cart, 'dev.ucp.shopping.cart');
        $body = WireJson::object($json);

        self::assertSame([], PinnedSchema::violations($version->value, 'shopping/cart.json', $json));
        self::assertSame(1500, WireJson::at($body, 'line_items', 0, 'item', 'list_price'));
        self::assertSame(['SPRING10'], WireJson::at($body, 'discounts', 'codes'));
        self::assertSame(250, WireJson::at($body, 'discounts', 'applied', 0, 'amount'));
        self::assertSame('newsletter', WireJson::at($body, 'attribution', 'utm_source'));
        self::assertSame('2026-12-01T10:00:00Z', WireJson::at($body, 'expires_at'));
    }

    #[Test]
    #[DataProvider('versions')]
    public function aMultiVariantProductWithRichMediaAndPoliciesSatisfiesTheSearchAndLookupSchemas(UcpProtocolVersion $version): void
    {
        $search = new CatalogSearchResult([$this->product()], new PaginationResponse(true, 'next-1', 42), [new Message(MessageType::Info, 'One result')], $this->policies(), $this->actions());
        $lookup = new CatalogLookupResult([$this->product()], [], $this->policies(), $this->actions());

        $searchJson = $this->wire($version, $this->catalogOperation('search_catalog'), $search, 'dev.ucp.shopping.catalog.search');
        $lookupJson = $this->wire($version, $this->catalogOperation('lookup_catalog'), $lookup, 'dev.ucp.shopping.catalog.lookup');

        self::assertSame([], PinnedSchema::violations($version->value, 'shopping/catalog_search.json#/$defs/search_response', $searchJson));
        self::assertSame([], PinnedSchema::violations($version->value, 'shopping/catalog_lookup.json#/$defs/lookup_response', $lookupJson));

        $product = WireJson::at(WireJson::object($searchJson), 'products', 0);
        self::assertIsArray($product);
        $variants = WireJson::at($product, 'variants');
        self::assertIsArray($variants);
        self::assertCount(2, $variants);
        self::assertSame(1500, WireJson::at($product, 'price_range', 'min', 'amount'));
        self::assertSame(1900, WireJson::at($product, 'price_range', 'max', 'amount'));
        self::assertSame(['used', 'refurbished'], WireJson::at($product, 'variants', 0, 'condition'));
        self::assertFalse(WireJson::has($product, 'variants', 1, 'condition'));
    }

    #[Test]
    #[DataProvider('versions')]
    public function aProductDetailNestsTheSelectionAndOptionsInsideTheProduct(UcpProtocolVersion $version): void
    {
        $detail = new ProductDetail(
            $this->product(),
            [new SelectedOption('Size', 'S', 's')],
            [new DetailProductOption('Size', [new DetailOptionValue(new OptionValue('S', 's'), true, true), new DetailOptionValue(new OptionValue('L', 'l'), false, true)])],
            [new Message(MessageType::Info, 'Detail')],
            $this->policies(),
            $this->actions(),
        );

        $json = $this->wire($version, $this->catalogOperation('get_product'), $detail, 'dev.ucp.shopping.catalog.lookup');
        $body = WireJson::object($json);

        self::assertSame([], PinnedSchema::violations($version->value, 'shopping/catalog_lookup.json#/$defs/get_product_response', $json));
        self::assertSame('Size', WireJson::at($body, 'product', 'selected', 0, 'name'));
        self::assertTrue(WireJson::has($body, 'product', 'options', 0, 'values'));
        self::assertFalse(WireJson::has($body, 'selected'));
    }

    /**
     * The expected members are the `applied_discount` and `allocation` properties of the pinned
     * `shopping/discount.json`, spelled out rather than read back from the encoder.
     */
    #[Test]
    #[DataProvider('versions')]
    public function anAppliedDiscountCarriesEveryMemberTheDiscountSchemaDefines(UcpProtocolVersion $version): void
    {
        $operation = $this->cartOperation('get_cart');
        $discounts = new Discounts(['VIP'], [
            new AppliedDiscount('VIP', 300, 'VIP', true, 'each', 2, true, 'loyalty_member', [new DiscountAllocation('$.line_items[0]', 300)]),
        ]);
        $cart = new Cart('cart_1', [new LineItem('li_1', new Item('sku_1', 'Mug', 1500), 1, [new Total('subtotal', 1500)])], 'EUR', [new Total('subtotal', 1500), new Total('total', 1200)], discounts: $discounts);

        $encoded = $this->encoder($version, $operation)->encode($operation, $cart);

        self::assertSame([], PinnedSchema::violations($version->value, 'shopping/cart.json', $this->wire($version, $operation, $cart, 'dev.ucp.shopping.cart')));
        self::assertSame([
            'codes' => ['VIP'],
            'applied' => [[
                'code' => 'VIP',
                'title' => 'VIP',
                'amount' => 300,
                'automatic' => true,
                'method' => 'each',
                'priority' => 2,
                'provisional' => true,
                'eligibility' => 'loyalty_member',
                'allocations' => [['path' => '$.line_items[0]', 'amount' => 300]],
            ]],
        ], $encoded['discounts']);
    }

    #[Test]
    public function anAppliedDiscountOmitsTheMembersItDoesNotSet(): void
    {
        $operation = $this->cartOperation('get_cart');
        $cart = new Cart('cart_1', [], 'EUR', [new Total('total', 0)], discounts: new Discounts([], [new AppliedDiscount('Welcome', 100)]));

        $encoded = $this->encoder(UcpProtocolVersion::V20260825, $operation)->encode($operation, $cart);

        self::assertSame(['applied' => [['title' => 'Welcome', 'amount' => 100]]], $encoded['discounts']);
    }

    #[Test]
    public function discountsWithoutCodesOrAppliedDiscountsEncodeAsAnEmptyObject(): void
    {
        $operation = $this->cartOperation('get_cart');
        $cart = new Cart('cart_1', [], 'EUR', [new Total('total', 0)], discounts: new Discounts());

        $encoded = $this->encoder(UcpProtocolVersion::V20260825, $operation)->encode($operation, $cart);

        self::assertSame('{}', json_encode($encoded['discounts'], \JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function theTwoVersionsDifferInWhatTheyCarry(): void
    {
        $search = new CatalogSearchResult([$this->product()], null, [], $this->policies(), $this->actions());
        $operation = $this->catalogOperation('search_catalog');

        $current = WireJson::object($this->wire(UcpProtocolVersion::V20260825, $operation, $search, 'dev.ucp.shopping.catalog.search'));
        $previous = WireJson::object($this->wire(UcpProtocolVersion::V20260408, $operation, $search, 'dev.ucp.shopping.catalog.search'));

        self::assertTrue(WireJson::has($current, 'policies'));
        self::assertTrue(WireJson::has($current, 'actions'));
        self::assertFalse(WireJson::has($previous, 'policies'));
        self::assertFalse(WireJson::has($previous, 'actions'));
        self::assertTrue(WireJson::has($current, 'products', 0, 'variants', 0, 'quantity_unit'));
        self::assertFalse(WireJson::has($previous, 'products', 0, 'variants', 0, 'quantity_unit'));
    }

    private function wire(UcpProtocolVersion $version, OperationDefinition $operation, object $result, string $capability): string
    {
        $encoder = $this->encoder($version, $operation);
        $pack = $this->createMock(ProtocolPackInterface::class);
        $pack->method('version')->willReturn($version);
        $pack->method('mapCapabilityName')->willReturnCallback(static fn (UcpCapability $capability): string => $capability->value);
        $context = new RequestContext(Transport::Rest, new HttpRequest('POST', 'https://shop.example/ucp/v1/x'), RuntimeConfig::builder('https://shop.example')->build(), 'req-1', null, $pack);

        $body = (new ResponseEnvelopeAssembler())->assemble($operation, $encoder->encode($operation, $result), $context);

        return json_encode($body, \JSON_THROW_ON_ERROR);
    }

    private function encoder(UcpProtocolVersion $version, OperationDefinition $operation): WireEncoderInterface
    {
        $candidates = $version === UcpProtocolVersion::V20260825
            ? [new \Ucp\Sdk\Protocol\Version\V20260825\CartCodec(), new \Ucp\Sdk\Protocol\Version\V20260825\CatalogCodec()]
            : [new \Ucp\Sdk\Protocol\Version\V20260408\CartCodec(), new \Ucp\Sdk\Protocol\Version\V20260408\CatalogCodec()];

        foreach ($candidates as $candidate) {
            if ($candidate->supports($operation)) {
                return $candidate;
            }
        }

        self::fail('No encoder supports ' . $operation->name);
    }

    private function cartOperation(string $name): OperationDefinition
    {
        return $this->operation(new CartModule($this->createMock(CartProviderInterface::class)), $name);
    }

    private function catalogOperation(string $name): OperationDefinition
    {
        return $this->operation(new CatalogModule($this->createMock(\Ucp\Sdk\Provider\CatalogProviderInterface::class)), $name);
    }

    private function operation(CartModule|CatalogModule $module, string $name): OperationDefinition
    {
        foreach ($module->operations() as $operation) {
            if ($operation->name === $name) {
                return $operation;
            }
        }

        self::fail('No operation ' . $name);
    }

    /**
     * @return list<Policy>
     */
    private function policies(): array
    {
        return [new Policy('dev.ucp.common.returns', new Description('30 days', '<p>30 days</p>', '30 days'), ['product'], 'https://shop.example/returns')];
    }

    private function actions(): Actions
    {
        return new Actions(['com.example.add_to_cart' => [new ActionInstance('act_1', ['label' => 'Add'])]]);
    }

    private function product(): Product
    {
        $media = [
            new Media('image', 'https://cdn.example/mug.jpg', 'A mug', 'Front', 800, 600),
            new Media('video', 'https://cdn.example/mug.mp4', null, null, 1280, 720, 12, new MediaPreview('https://cdn.example/mug-preview.jpg', 320, 180), [new MediaSource('https://cdn.example/mug.webm', 'video/webm', 'webm', 1280, 720, 1024)]),
        ];
        $options = [new ProductOption('Size', [new OptionValue('S', 's'), new OptionValue('L', 'l')])];
        $small = new ProductVariant(
            'var_s',
            'Mug S',
            Description::plain('Small mug'),
            new Money(1500, 'EUR'),
            sku: 'MUG-S',
            barcodes: [new Barcode('gtin', '4006381333931')],
            handle: 'mug-s',
            url: 'https://shop.example/mug?v=s',
            categories: [new Category('Kitchen > Mugs', 'shop')],
            listPrice: new Money(1800, 'EUR'),
            quantityUnit: new QuantityUnit(new Unit('pcs', 'pieces'), 1),
            unitPrice: new UnitPrice(new Money(1500, 'EUR'), new Measure(new Unit('ml', 'ml'), 300), new Measure(new Unit('l', 'litre'), 1)),
            availability: new Availability(true, 'in_stock'),
            options: [new SelectedOption('Size', 'S', 's')],
            media: $media,
            rating: new Rating(4.5, 5, 1, 10),
            tags: ['ceramic'],
            metadata: ['origin' => 'PT'],
            seller: new Seller('Mug Co', [new Link('about', 'https://shop.example/about')]),
            inputs: [new \Ucp\Sdk\Domain\Catalog\InputCorrelation('var_s', 'exact')],
            condition: ['used', 'refurbished'],
        );
        $large = new ProductVariant('var_l', 'Mug L', new Description(null, '<p>Large mug</p>'), new Money(1900, 'EUR'), options: [new SelectedOption('Size', 'L', 'l')], availability: new Availability(false, 'out_of_stock'), inputs: [new \Ucp\Sdk\Domain\Catalog\InputCorrelation('var_l', 'featured')]);

        return new Product('prod_1', 'Mug', Description::plain('A mug'), [$small, $large], 'mug', 'https://shop.example/mug', [new Category('Mugs')], $media, $options, new Rating(4.5, 5, 1, 10), ['kitchen'], ['brand' => 'Mug Co']);
    }
}
