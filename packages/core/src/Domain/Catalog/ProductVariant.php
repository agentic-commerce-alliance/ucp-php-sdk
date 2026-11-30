<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Catalog;

use Ucp\Sdk\Domain\Common\Description;
use Ucp\Sdk\Domain\Common\Media;
use Ucp\Sdk\Domain\Common\Money;
use Ucp\Sdk\Domain\Common\QuantityUnit;
use Ucp\Sdk\Domain\Common\UnitPrice;

/**
 * One purchasable configuration of a product: a size and colour, a pack size, a licence tier.
 *
 * `$id` is what a cart line item refers to. `$description` is required by the spec; a host
 * without a variant text repeats the product's. `$inputs` is only set on lookup results, where
 * the spec requires it. `$quantityUnit` is 2026-08-25 only.
 */
final readonly class ProductVariant
{
    /**
     * @param list<Barcode>          $barcodes
     * @param list<Category>         $categories
     * @param list<SelectedOption>   $options
     * @param list<Media>            $media
     * @param list<string>           $tags
     * @param array<string, mixed>   $metadata
     * @param list<InputCorrelation> $inputs
     */
    public function __construct(
        public string $id,
        public string $title,
        public Description $description,
        public Money $price,
        public ?string $sku = null,
        public array $barcodes = [],
        public ?string $handle = null,
        public ?string $url = null,
        public array $categories = [],
        public ?Money $listPrice = null,
        public ?QuantityUnit $quantityUnit = null,
        public ?UnitPrice $unitPrice = null,
        public ?Availability $availability = null,
        public array $options = [],
        public array $media = [],
        public ?Rating $rating = null,
        public array $tags = [],
        public array $metadata = [],
        public ?Seller $seller = null,
        public array $inputs = [],
    ) {
        if (trim($id) === '') {
            throw new \InvalidArgumentException('A variant needs an id.');
        }

        if ($listPrice !== null && $listPrice->currency !== $price->currency) {
            throw new \InvalidArgumentException('A variant list price is in the same currency as its price.');
        }
    }
}
