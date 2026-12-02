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
final class Product
{
    public readonly PriceRange $priceRange;

    public readonly ?PriceRange $listPriceRange;

    /**
     * @param list<ProductVariant> $variants
     * @param list<Category>                 $categories
     * @param list<Media>                    $media
     * @param list<ProductOption>            $options
     * @param list<string>                   $tags
     * @param array<string, mixed>           $metadata
     */
    public function __construct(
        public readonly string $id,
        public readonly string $title,
        public readonly Description $description,
        public readonly array $variants,
        public readonly ?string $handle = null,
        public readonly ?string $url = null,
        public readonly array $categories = [],
        public readonly array $media = [],
        public readonly array $options = [],
        public readonly ?Rating $rating = null,
        public readonly array $tags = [],
        public readonly array $metadata = [],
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

    /**
     * The same product carrying other variants. `$priceRange` and `$listPriceRange` are computed
     * again from them, and an empty list is refused as it is by the constructor.
     *
     * @param list<ProductVariant> $variants
     */
    public function withVariants(array $variants): self
    {
        return new self(
            $this->id,
            $this->title,
            $this->description,
            $variants,
            $this->handle,
            $this->url,
            $this->categories,
            $this->media,
            $this->options,
            $this->rating,
            $this->tags,
            $this->metadata,
        );
    }
}
