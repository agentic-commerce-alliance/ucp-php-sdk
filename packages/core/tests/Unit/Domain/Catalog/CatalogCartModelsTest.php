<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Domain\Catalog;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Domain\Cart\AppliedDiscount;
use Ucp\Sdk\Domain\Cart\Cart;
use Ucp\Sdk\Domain\Cart\CartCreateCommand;
use Ucp\Sdk\Domain\Cart\CartReference;
use Ucp\Sdk\Domain\Cart\CartUpdateCommand;
use Ucp\Sdk\Domain\Cart\DiscountAllocation;
use Ucp\Sdk\Domain\Cart\Discounts;
use Ucp\Sdk\Domain\Catalog\Availability;
use Ucp\Sdk\Domain\Catalog\Barcode;
use Ucp\Sdk\Domain\Catalog\CatalogLookupQuery;
use Ucp\Sdk\Domain\Catalog\CatalogLookupResult;
use Ucp\Sdk\Domain\Catalog\CatalogSearchQuery;
use Ucp\Sdk\Domain\Catalog\CatalogSearchResult;
use Ucp\Sdk\Domain\Catalog\Category;
use Ucp\Sdk\Domain\Catalog\DetailOptionValue;
use Ucp\Sdk\Domain\Catalog\DetailProductOption;
use Ucp\Sdk\Domain\Catalog\InputCorrelation;
use Ucp\Sdk\Domain\Catalog\OptionValue;
use Ucp\Sdk\Domain\Catalog\PaginationRequest;
use Ucp\Sdk\Domain\Catalog\PaginationResponse;
use Ucp\Sdk\Domain\Catalog\PriceFilter;
use Ucp\Sdk\Domain\Catalog\PriceRange;
use Ucp\Sdk\Domain\Catalog\Product;
use Ucp\Sdk\Domain\Catalog\ProductDetail;
use Ucp\Sdk\Domain\Catalog\ProductOption;
use Ucp\Sdk\Domain\Catalog\ProductQuery;
use Ucp\Sdk\Domain\Catalog\ProductVariant;
use Ucp\Sdk\Domain\Catalog\Rating;
use Ucp\Sdk\Domain\Catalog\SearchFilters;
use Ucp\Sdk\Domain\Catalog\SelectedOption;
use Ucp\Sdk\Domain\Catalog\Seller;
use Ucp\Sdk\Domain\Common\Description;
use Ucp\Sdk\Domain\Common\Item;
use Ucp\Sdk\Domain\Common\LineItem;
use Ucp\Sdk\Domain\Common\Money;
use Ucp\Sdk\Domain\Common\Total;

#[CoversClass(AppliedDiscount::class)]
#[CoversClass(Cart::class)]
#[CoversClass(CartCreateCommand::class)]
#[CoversClass(CartReference::class)]
#[CoversClass(CartUpdateCommand::class)]
#[CoversClass(DiscountAllocation::class)]
#[CoversClass(Discounts::class)]
#[CoversClass(Availability::class)]
#[CoversClass(Barcode::class)]
#[CoversClass(CatalogLookupQuery::class)]
#[CoversClass(CatalogLookupResult::class)]
#[CoversClass(CatalogSearchQuery::class)]
#[CoversClass(CatalogSearchResult::class)]
#[CoversClass(Category::class)]
#[CoversClass(DetailOptionValue::class)]
#[CoversClass(DetailProductOption::class)]
#[CoversClass(InputCorrelation::class)]
#[CoversClass(OptionValue::class)]
#[CoversClass(PaginationRequest::class)]
#[CoversClass(PaginationResponse::class)]
#[CoversClass(PriceFilter::class)]
#[CoversClass(PriceRange::class)]
#[CoversClass(Product::class)]
#[CoversClass(ProductDetail::class)]
#[CoversClass(ProductOption::class)]
#[CoversClass(ProductQuery::class)]
#[CoversClass(ProductVariant::class)]
#[CoversClass(Rating::class)]
#[CoversClass(SearchFilters::class)]
#[CoversClass(SelectedOption::class)]
#[CoversClass(Seller::class)]
final class CatalogCartModelsTest extends TestCase
{
    /**
     * @return iterable<string, array{\Closure(): object}>
     */
    public static function invalidModels(): iterable
    {
        yield 'price range across currencies' => [static fn (): object => new PriceRange(new Money(1, 'EUR'), new Money(2, 'USD'))];
        yield 'price range with min above max' => [static fn (): object => new PriceRange(new Money(3, 'EUR'), new Money(2, 'EUR'))];
        yield 'price range built across currencies' => [static fn (): object => PriceRange::fromPrices([new Money(1, 'EUR'), new Money(2, 'USD')])];
        yield 'product without an id' => [static fn (): object => new Product(' ', 'T', Description::plain('d'), [self::variant('v', 100)])];
        yield 'product without variants' => [static fn (): object => new Product('p', 'T', Description::plain('d'), [])];
        yield 'variant without an id' => [static fn (): object => self::variant('', 100)];
        yield 'variant with a list price in another currency' => [static fn (): object => new ProductVariant('v', 'T', Description::plain('d'), new Money(1, 'EUR'), listPrice: new Money(2, 'USD'))];
        yield 'variant with a repeated condition' => [static fn (): object => new ProductVariant('v', 'T', Description::plain('d'), new Money(1, 'EUR'), condition: ['used', 'used'])];
        yield 'variant with an empty condition' => [static fn (): object => new ProductVariant('v', 'T', Description::plain('d'), new Money(1, 'EUR'), condition: [''])];
        yield 'item with a negative list price' => [static fn (): object => new Item('v', listPrice: -1)];
        yield 'rating with a negative value' => [static fn (): object => new Rating(-1, 5)];
        yield 'rating with a negative scale minimum' => [static fn (): object => new Rating(1, 5, -1)];
        yield 'rating with a zero scale maximum' => [static fn (): object => new Rating(0, 0)];
        yield 'rating with a negative count' => [static fn (): object => new Rating(1, 5, 1, -1)];
        yield 'next page without a cursor' => [static fn (): object => new PaginationResponse(true)];
        yield 'next page with an empty cursor' => [static fn (): object => new PaginationResponse(true, '')];
        yield 'lookup without ids' => [static fn (): object => new CatalogLookupQuery([])];
        yield 'cart without an id' => [static fn (): object => new Cart(' ', [], 'EUR', [])];
        yield 'create command without line items' => [static fn (): object => new CartCreateCommand([])];
        yield 'update command without line items' => [static fn (): object => new CartUpdateCommand(null, [])];
        yield 'discount with an unknown method' => [static fn (): object => new AppliedDiscount('t', 1, method: 'some')];
        yield 'discount with a zero priority' => [static fn (): object => new AppliedDiscount('t', 1, priority: 0)];
    }

    /**
     * @param \Closure(): object $build
     */
    #[Test]
    #[DataProvider('invalidModels')]
    public function itRefusesAModelThatBreaksItsInvariant(\Closure $build): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $build();
    }

    #[Test]
    public function aProductComputesItsPriceRangeFromItsVariants(): void
    {
        $product = new Product('p', 'T', Description::plain('d'), [self::variant('a', 1900), self::variant('b', 1500), self::variant('c', 1700)]);

        self::assertSame(1500, $product->priceRange->min->amount);
        self::assertSame(1900, $product->priceRange->max->amount);
        self::assertNull($product->listPriceRange);
    }

    #[Test]
    public function aProductComputesItsListPriceRangeFromTheVariantsThatHaveOne(): void
    {
        $withList = new ProductVariant('a', 'T', Description::plain('d'), new Money(1000, 'EUR'), listPrice: new Money(2000, 'EUR'));
        $other = new ProductVariant('b', 'T', Description::plain('d'), new Money(900, 'EUR'), listPrice: new Money(1500, 'EUR'));

        $product = new Product('p', 'T', Description::plain('d'), [$withList, self::variant('c', 800), $other]);

        self::assertNotNull($product->listPriceRange);
        self::assertSame(1500, $product->listPriceRange->min->amount);
        self::assertSame(2000, $product->listPriceRange->max->amount);
    }

    #[Test]
    public function aSinglePriceIsARangeOfOne(): void
    {
        $range = PriceRange::fromPrices([new Money(5, 'EUR')]);

        self::assertSame(5, $range->min->amount);
        self::assertSame(5, $range->max->amount);
    }

    #[Test]
    public function theCatalogValueModelsHoldWhatTheyAreGiven(): void
    {
        $product = new Product('p', 'T', Description::plain('d'), [self::variant('v', 100)]);
        $filters = new SearchFilters(['Mugs'], new PriceFilter(1, 9), ['x' => 1]);
        $detail = new ProductDetail($product, [new SelectedOption('Size', 'S', 's')], [new DetailProductOption('Size', [new DetailOptionValue(new OptionValue('S', 's'), true, false)])]);

        self::assertSame(9, $filters->price?->max);
        self::assertSame('Mugs', $filters->categories[0]);
        self::assertSame('s', $detail->selected[0]->id);
        self::assertFalse($detail->options[0]->values[0]->exists);
        self::assertSame('S', (new ProductOption('Size', [new OptionValue('S')]))->values[0]->label);
        self::assertSame('gtin', (new Barcode('gtin', '1'))->type);
        self::assertTrue((new Availability(true, 'in_stock'))->available);
        self::assertSame('exact', (new InputCorrelation('v', 'exact'))->match);
        self::assertSame('Co', (new Seller('Co'))->name);
        self::assertSame(4.5, (new Rating(4.5, 5))->value);
        self::assertSame('q', (new CatalogSearchQuery('q', $filters, new PaginationRequest('c', 5)))->query);
        self::assertSame(['p'], (new CatalogLookupQuery(['p']))->ids);
        self::assertSame('p', (new ProductQuery('p', [new SelectedOption('Size', 'S')]))->id);
        self::assertSame('c', (new CatalogSearchResult([$product], new PaginationResponse(true, 'c')))->pagination?->cursor);
        self::assertSame([$product], (new CatalogLookupResult([$product]))->products);
    }

    #[Test]
    public function aCartKeepsEverythingWhenDiscountsAreAttached(): void
    {
        $line = new LineItem('li', new Item('sku', 'Mug', 100), 1, [new Total('total', 100)]);
        $cart = new Cart('c', [$line], 'EUR', [new Total('total', 100)], continueUrl: 'https://shop.example/c', expiresAt: new \DateTimeImmutable('2026-12-01T00:00:00Z'));
        $discounts = new Discounts(['A'], [new AppliedDiscount('A', 10, 'A', true, 'each', 2, true, 'eligible', [new DiscountAllocation('$.line_items[0]', 10)])]);

        $discounted = $cart->withDiscounts($discounts);

        self::assertNull($cart->discounts);
        self::assertSame($discounts, $discounted->discounts);
        self::assertSame('c', $discounted->id);
        self::assertSame([$line], $discounted->lineItems);
        self::assertSame('https://shop.example/c', $discounted->continueUrl);
        self::assertSame('2026-12-01', $discounted->expiresAt?->format('Y-m-d'));
        self::assertSame(10, $discounts->applied[0]->allocations[0]->amount);
    }

    #[Test]
    public function theCartCommandsCarryTheirInputs(): void
    {
        $line = new LineItem(null, new Item('sku'), 1);

        self::assertSame(['A'], (new CartCreateCommand([$line], discountCodes: ['A']))->discountCodes);
        self::assertSame('c1', (new CartUpdateCommand('c1', [$line]))->bodyId);
        self::assertNull((new CartUpdateCommand(null, [$line]))->bodyId);
        self::assertSame('c1', (new CartReference('c1'))->id);
    }

    private static function variant(string $id, int $price): ProductVariant
    {
        return new ProductVariant($id, 'T', Description::plain('d'), new Money($price, 'EUR'));
    }
}
