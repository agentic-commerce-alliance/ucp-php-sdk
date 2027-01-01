<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Domain\Catalog;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Domain\Catalog\Barcode;
use Ucp\Sdk\Domain\Catalog\Category;
use Ucp\Sdk\Domain\Catalog\InputCorrelation;
use Ucp\Sdk\Domain\Catalog\Product;
use Ucp\Sdk\Domain\Catalog\ProductVariant;
use Ucp\Sdk\Domain\Catalog\Rating;
use Ucp\Sdk\Domain\Catalog\Seller;
use Ucp\Sdk\Domain\Common\Description;
use Ucp\Sdk\Domain\Common\Money;

#[CoversClass(Product::class)]
#[CoversClass(ProductVariant::class)]
final class CatalogWithersTest extends TestCase
{
    #[Test]
    public function withInputsReturnsACopyThatDiffersOnlyInItsInputs(): void
    {
        $variant = new ProductVariant(
            'v1',
            'Variant',
            Description::plain('d'),
            new Money(100, 'EUR'),
            'SKU-1',
            [new Barcode('gtin', '4006381333931')],
            'handle',
            'https://example.test/v1',
            [new Category('c1')],
            new Money(150, 'EUR'),
            tags: ['tag'],
            metadata: ['k' => 'v'],
            seller: new Seller('Seller'),
            condition: ['used'],
        );
        $inputs = [new InputCorrelation('p1', 'featured'), new InputCorrelation('v1', 'exact')];

        $copy = $variant->withInputs($inputs);

        self::assertNotSame($variant, $copy);
        self::assertSame($inputs, $copy->inputs);
        self::assertSame([], $variant->inputs);
        self::assertEquals(
            array_diff_key(get_object_vars($variant), ['inputs' => true]),
            array_diff_key(get_object_vars($copy), ['inputs' => true]),
        );
    }

    #[Test]
    public function withInputsReplacesInputsAlreadySet(): void
    {
        $variant = $this->variant()->withInputs([new InputCorrelation('a')]);

        $copy = $variant->withInputs([new InputCorrelation('b', 'exact')]);

        self::assertSame('b', $copy->inputs[0]->id);
        self::assertSame('a', $variant->inputs[0]->id);
    }

    #[Test]
    public function withVariantsReturnsACopyWithRecomputedPriceRanges(): void
    {
        $cheap = $this->variant('v1', 100);
        $product = new Product(
            'p1',
            'Product',
            Description::plain('d'),
            [$cheap],
            'handle',
            'https://example.test/p1',
            [new Category('c1')],
            [],
            [],
            new Rating(4.5, 5, 1, 3),
            ['tag'],
            ['k' => 'v'],
        );
        $variants = [$cheap, $this->variant('v2', 300, 400)];

        $copy = $product->withVariants($variants);

        self::assertNotSame($product, $copy);
        self::assertSame($variants, $copy->variants);
        self::assertSame(100, $copy->priceRange->min->amount);
        self::assertSame(300, $copy->priceRange->max->amount);
        self::assertSame(400, $copy->listPriceRange?->min->amount);
        self::assertSame([$cheap], $product->variants);
        self::assertSame(100, $product->priceRange->max->amount);
        self::assertNull($product->listPriceRange);

        $derived = ['variants' => true, 'priceRange' => true, 'listPriceRange' => true];
        self::assertEquals(
            array_diff_key(get_object_vars($product), $derived),
            array_diff_key(get_object_vars($copy), $derived),
        );
    }

    #[Test]
    public function withVariantsRefusesAnEmptyList(): void
    {
        $product = new Product('p1', 'Product', Description::plain('d'), [$this->variant()]);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('A product needs at least one variant.');

        $product->withVariants([]);
    }

    private function variant(string $id = 'v1', int $price = 100, ?int $listPrice = null): ProductVariant
    {
        return new ProductVariant(
            $id,
            'Variant',
            Description::plain('d'),
            new Money($price, 'EUR'),
            listPrice: $listPrice === null ? null : new Money($listPrice, 'EUR'),
        );
    }
}
