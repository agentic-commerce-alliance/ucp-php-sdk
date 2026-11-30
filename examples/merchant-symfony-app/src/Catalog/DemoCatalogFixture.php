<?php

declare(strict_types=1);

namespace Ucp\Example\Merchant\Catalog;

use Ucp\Sdk\Domain\Catalog\Availability;
use Ucp\Sdk\Domain\Catalog\Category;
use Ucp\Sdk\Domain\Catalog\InputCorrelation;
use Ucp\Sdk\Domain\Catalog\OptionValue;
use Ucp\Sdk\Domain\Catalog\Product;
use Ucp\Sdk\Domain\Catalog\ProductOption;
use Ucp\Sdk\Domain\Catalog\ProductVariant;
use Ucp\Sdk\Domain\Catalog\Rating;
use Ucp\Sdk\Domain\Catalog\SelectedOption;
use Ucp\Sdk\Domain\Common\Description;
use Ucp\Sdk\Domain\Common\Measure;
use Ucp\Sdk\Domain\Common\Media;
use Ucp\Sdk\Domain\Common\MediaPreview;
use Ucp\Sdk\Domain\Common\MediaSource;
use Ucp\Sdk\Domain\Common\Money;
use Ucp\Sdk\Domain\Common\Policy;
use Ucp\Sdk\Domain\Common\QuantityUnit;
use Ucp\Sdk\Domain\Common\Unit;
use Ucp\Sdk\Domain\Common\UnitPrice;

/**
 * Deterministic reference catalog covering:
 * - multi-variant pricing (real distinct min..max price_range + list_price_range)
 * - rich Media (images + video with preview, sources, duration)
 * - quantity_unit & unit_price
 * - buyer policies (return & shipping)
 * - deterministic out-of-stock SKU (`sku-out-of-stock`)
 */
final readonly class DemoCatalogFixture
{
    public const OUT_OF_STOCK_SKU = 'sku-out-of-stock';

    public const CURRENCY = 'USD';

    /**
     * @return list<Product>
     */
    public function products(string $baseUri): array
    {
        $base = rtrim($baseUri, '/');

        return [
            $this->trailJacket($base),
            $this->merinoSocks($base),
            $this->summitPack($base),
        ];
    }

    /**
     * @return list<Policy>
     */
    public function defaultPolicies(string $baseUri): array
    {
        $base = rtrim($baseUri, '/');

        return [
            new Policy(
                'dev.ucp.policy.return',
                new Description('Free 30-day returns on unworn gear with original tags.'),
                ['$.line_items'],
                $base . '/policies/returns',
            ),
            new Policy(
                'dev.ucp.policy.shipping',
                new Description('Standard shipping $5.00 (3-5 days) or Express $15.00 (1-2 days).'),
                ['$.totals'],
                $base . '/policies/shipping',
            ),
        ];
    }

    /**
     * @return array{product: Product, variant: ProductVariant}|null
     */
    public function findVariant(string $baseUri, string $idOrSku): ?array
    {
        foreach ($this->products($baseUri) as $product) {
            foreach ($product->variants as $variant) {
                if ($variant->id === $idOrSku || $variant->sku === $idOrSku || $product->id === $idOrSku) {
                    return ['product' => $product, 'variant' => $variant];
                }
            }
        }

        return null;
    }

    /**
     * @param list<InputCorrelation> $inputs
     */
    public function withInputs(Product $product, array $inputs): Product
    {
        $variants = array_map(
            static fn (ProductVariant $v): ProductVariant => new ProductVariant(
                $v->id,
                $v->title,
                $v->description,
                $v->price,
                $v->sku,
                $v->barcodes,
                $v->handle,
                $v->url,
                $v->categories,
                $v->listPrice,
                $v->quantityUnit,
                $v->unitPrice,
                $v->availability,
                $v->options,
                $v->media,
                $v->rating,
                $v->tags,
                $v->metadata,
                $v->seller,
                $inputs,
            ),
            $product->variants,
        );

        return new Product(
            $product->id,
            $product->title,
            $product->description,
            $variants,
            $product->handle,
            $product->url,
            $product->categories,
            $product->media,
            $product->options,
            $product->rating,
            $product->tags,
            $product->metadata,
        );
    }

    private function trailJacket(string $base): Product
    {
        $desc = new Description('Waterproof 3-layer alpine shell engineered for high-output mountain trails.');
        $piece = new Unit('C62', 'each');
        $qtyUnit = new QuantityUnit($piece, 1);
        $category = new Category('Apparel & Accessories > Outerwear > Jackets', 'google_product_category');

        $heroImage = new Media(
            'image',
            $base . '/media/trail-jacket-front.jpg',
            'Alpine Trail Jacket front view',
            'trail-jacket-front',
            1600,
            1200,
            null,
            new MediaPreview($base . '/media/trail-jacket-front-thumb.jpg', 400, 300),
            [
                new MediaSource($base . '/media/trail-jacket-front.webp', 'image/webp', 'webp', 1600, 1200, 142000),
                new MediaSource($base . '/media/trail-jacket-front.jpg', 'image/jpeg', 'jpeg', 1600, 1200, 210000),
            ],
        );

        $walkthroughVideo = new Media(
            'video',
            $base . '/media/trail-jacket-overview.mp4',
            'Alpine Trail Jacket feature walkthrough',
            'trail-jacket-overview',
            1920,
            1080,
            45,
            new MediaPreview($base . '/media/trail-jacket-poster.jpg', 1280, 720),
            [
                new MediaSource($base . '/media/trail-jacket-overview.mp4', 'video/mp4', 'mp4', 1920, 1080, 8400000),
            ],
        );

        $sizes = [
            ['id' => 'sku-jacket-s', 'sku' => 'TRL-JKT-S', 'size' => 'S', 'price' => 14900, 'list' => 18900],
            ['id' => 'sku-jacket-m', 'sku' => 'TRL-JKT-M', 'size' => 'M', 'price' => 15900, 'list' => 19900],
            ['id' => 'sku-jacket-l', 'sku' => 'TRL-JKT-L', 'size' => 'L', 'price' => 16900, 'list' => 20900],
        ];

        $variants = [];

        foreach ($sizes as $s) {
            $variants[] = new ProductVariant(
                $s['id'],
                'Alpine Trail Jacket - Size ' . $s['size'],
                $desc,
                new Money($s['price'], self::CURRENCY),
                sku: $s['sku'],
                handle: 'alpine-trail-jacket-' . strtolower($s['size']),
                url: $base . '/products/alpine-trail-jacket?size=' . $s['size'],
                categories: [$category],
                listPrice: new Money($s['list'], self::CURRENCY),
                quantityUnit: $qtyUnit,
                availability: new Availability(true, 'in_stock'),
                options: [new SelectedOption('Size', $s['size'], strtolower($s['size']))],
                media: [$heroImage],
                rating: new Rating(4.8, 5, 1, 142),
                tags: ['jacket', 'outdoor', 'waterproof'],
            );
        }

        return new Product(
            'prod-trail-jacket',
            'Alpine Trail Jacket',
            $desc,
            $variants,
            handle: 'alpine-trail-jacket',
            url: $base . '/products/alpine-trail-jacket',
            categories: [$category],
            media: [$heroImage, $walkthroughVideo],
            options: [
                new ProductOption('Size', [
                    new OptionValue('S', 's'),
                    new OptionValue('M', 'm'),
                    new OptionValue('L', 'l'),
                ]),
            ],
            rating: new Rating(4.8, 5, 1, 142),
            tags: ['jacket', 'outdoor', 'waterproof'],
        );
    }

    private function merinoSocks(string $base): Product
    {
        $desc = new Description('Cushioned 2-pack merino wool hiking socks with reinforced heel and toe.');
        $pair = new Unit('PR', 'pair');
        $qtyUnit = new QuantityUnit($pair, 1);
        $unitPrice = new UnitPrice(
            new Money(1200, self::CURRENCY),
            new Measure($pair, 2),
            new Measure($pair, 1),
        );
        $category = new Category('Apparel & Accessories > Socks', 'google_product_category');
        $image = new Media('image', $base . '/media/merino-socks.jpg', 'Merino Hiking Socks 2-pack', 'merino-socks', 1000, 1000);

        $variant = new ProductVariant(
            'sku-socks-m',
            'Merino Hiking Socks (2-Pack) - M',
            $desc,
            new Money(2400, self::CURRENCY),
            sku: 'MRN-SCK-M',
            handle: 'merino-hiking-socks-m',
            url: $base . '/products/merino-hiking-socks',
            categories: [$category],
            listPrice: new Money(2800, self::CURRENCY),
            quantityUnit: $qtyUnit,
            unitPrice: $unitPrice,
            availability: new Availability(true, 'in_stock'),
            options: [new SelectedOption('Size', 'M', 'm')],
            media: [$image],
            rating: new Rating(4.6, 5, 1, 89),
            tags: ['socks', 'merino', 'hiking'],
        );

        return new Product(
            'prod-merino-socks',
            'Merino Hiking Socks (2-Pack)',
            $desc,
            [$variant],
            handle: 'merino-hiking-socks',
            url: $base . '/products/merino-hiking-socks',
            categories: [$category],
            media: [$image],
            options: [new ProductOption('Size', [new OptionValue('M', 'm')])],
            rating: new Rating(4.6, 5, 1, 89),
            tags: ['socks', 'merino', 'hiking'],
        );
    }

    private function summitPack(string $base): Product
    {
        $desc = new Description('45L alpine climbing pack (currently sold out for deterministic out-of-stock testing).');
        $category = new Category('Luggage & Bags > Backpacks', 'google_product_category');
        $image = new Media('image', $base . '/media/summit-pack.jpg', 'Limited Summit Pack 45L', 'summit-pack', 1200, 1200);

        $variant = new ProductVariant(
            self::OUT_OF_STOCK_SKU,
            'Limited Summit Pack 45L',
            $desc,
            new Money(29900, self::CURRENCY),
            sku: 'SMT-PCK-45',
            handle: 'limited-summit-pack',
            url: $base . '/products/limited-summit-pack',
            categories: [$category],
            availability: new Availability(false, 'out_of_stock'),
            media: [$image],
            tags: ['backpack', 'climbing', 'limited'],
        );

        return new Product(
            'prod-summit-pack',
            'Limited Summit Pack 45L',
            $desc,
            [$variant],
            handle: 'limited-summit-pack',
            url: $base . '/products/limited-summit-pack',
            categories: [$category],
            media: [$image],
            tags: ['backpack', 'climbing', 'limited'],
        );
    }
}
