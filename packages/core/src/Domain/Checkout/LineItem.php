<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Checkout;

/**
 * A checkout line item. On a request only `itemId` and `quantity` are required (`id` is omitted on
 * create); `title`, `price`, `imageUrl` and `totals` are business-computed and appear on responses.
 */
final readonly class LineItem
{
    /**
     * @param list<Total> $totals
     */
    public function __construct(
        public string $itemId,
        public int $quantity,
        public ?string $id = null,
        public ?string $title = null,
        public ?int $price = null,
        public ?string $imageUrl = null,
        public array $totals = [],
        public ?string $parentId = null,
    ) {
        if ($quantity < 1) {
            throw new \InvalidArgumentException('A line item quantity must be at least 1.');
        }
    }
}
