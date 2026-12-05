<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Common;

/**
 * The product a line item refers to. A request names it by `$id` alone (plus an optional
 * quantity unit); a response also carries the business's `$title`, unit `$price` in minor units,
 * `$unitPrice` and `$imageUrl`.
 */
final class Item
{
    public function __construct(
        public readonly string $id,
        public readonly ?string $title = null,
        public readonly ?int $price = null,
        public readonly ?QuantityUnit $quantityUnit = null,
        public readonly ?UnitPrice $unitPrice = null,
        public readonly ?string $imageUrl = null,
    ) {
        if (trim($id) === '') {
            throw new \InvalidArgumentException('An item needs an id.');
        }

        if ($price !== null && $price < 0) {
            throw new \InvalidArgumentException('An item price cannot be negative.');
        }
    }
}
