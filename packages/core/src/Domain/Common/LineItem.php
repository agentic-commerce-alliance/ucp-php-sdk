<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Common;

/**
 * One line of a cart, checkout or order.
 *
 * A request leaves `$id` empty on create (the business assigns it) and may send it on update;
 * a response always has `$id`, `$item->title`, `$item->price` and `$totals`.
 */
final class LineItem
{
    /**
     * @param list<Total> $totals
     */
    public function __construct(
        public readonly ?string $id,
        public readonly Item $item,
        public readonly int $quantity,
        public readonly array $totals = [],
        public readonly ?string $parentId = null,
    ) {
        if ($quantity < 1) {
            throw new \InvalidArgumentException('A line item quantity is at least 1.');
        }
    }
}
