<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Catalog;

use Ucp\Sdk\Domain\Common\Description;
use Ucp\Sdk\Domain\Common\Media;
use Ucp\Sdk\Domain\Common\Money;

/**
 * A product and every variant a buyer can pick from. Always has at least one variant: a product
 * with no options has one default variant.
 *
 * `$priceRange` is computed from the variants at construction, so it is the real minimum and
 * maximum and never a single price repeated twice. `$listPriceRange` is the same over the
 * variants that carry a list price, and null when none does.
 */
final readonly class Product
{
    public PriceRange $priceRange;

    public ?PriceRange $listPriceRange;

    /**
     * @param list<ProductVariant> $variants
     * @param list<Category>                 $categories
     * @param list<Media>                    $media
     * @param list<ProductOption>            $options
     * @param list<string>                   $tags
     * @param array<string, mixed>           $metadata
     */
    public function __construct(
        public string $id,
        public string $title,
        public Description $description,
        public array $variants,
        public ?string $handle = null,
        public ?string $url = null,
        public array $categories = [],
        public array $media = [],
        public array $options = [],
        public ?Rating $rating = null,
        public array $tags = [],
        public array $metadata = [],
    ) {
        if (trim($id) === '') {
            throw new \InvalidArgumentException('A product needs an id.');
        }

        if ($variants === []) {
            throw new \InvalidArgumentException('A product needs at least one variant.');
        }

        $this->priceRange = PriceRange::fromPrices(array_map(static fn (ProductVariant $variant): Money => $variant->price, $variants));

        $listPrices = [];

        foreach ($variants as $variant) {
            if ($variant->listPrice !== null) {
                $listPrices[] = $variant->listPrice;
            }
        }

        $this->listPriceRange = $listPrices === [] ? null : PriceRange::fromPrices($listPrices);
    }
}
