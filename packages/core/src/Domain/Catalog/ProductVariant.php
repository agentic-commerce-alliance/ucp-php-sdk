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
final class ProductVariant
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
        public readonly string $id,
        public readonly string $title,
        public readonly Description $description,
        public readonly Money $price,
        public readonly ?string $sku = null,
        public readonly array $barcodes = [],
        public readonly ?string $handle = null,
        public readonly ?string $url = null,
        public readonly array $categories = [],
        public readonly ?Money $listPrice = null,
        public readonly ?QuantityUnit $quantityUnit = null,
        public readonly ?UnitPrice $unitPrice = null,
        public readonly ?Availability $availability = null,
        public readonly array $options = [],
        public readonly array $media = [],
        public readonly ?Rating $rating = null,
        public readonly array $tags = [],
        public readonly array $metadata = [],
        public readonly ?Seller $seller = null,
        public readonly array $inputs = [],
    ) {
        if (trim($id) === '') {
            throw new \InvalidArgumentException('A variant needs an id.');
        }

        if ($listPrice !== null && $listPrice->currency !== $price->currency) {
            throw new \InvalidArgumentException('A variant list price is in the same currency as its price.');
        }
    }

    /**
     * The same variant answering the given lookup identifiers. The schemas of both 2026-04-08 and
     * 2026-08-25 require at least one entry (`minItems: 1`) on a variant in a lookup result and
     * define none elsewhere; the encoder leaves an empty list off the wire.
     *
     * @param list<InputCorrelation> $inputs
     */
    public function withInputs(array $inputs): self
    {
        return new self(
            $this->id,
            $this->title,
            $this->description,
            $this->price,
            $this->sku,
            $this->barcodes,
            $this->handle,
            $this->url,
            $this->categories,
            $this->listPrice,
            $this->quantityUnit,
            $this->unitPrice,
            $this->availability,
            $this->options,
            $this->media,
            $this->rating,
            $this->tags,
            $this->metadata,
            $this->seller,
            $inputs,
        );
    }
}
