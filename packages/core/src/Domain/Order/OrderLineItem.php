<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Order;

use Ucp\Sdk\Domain\Common\Item;
use Ucp\Sdk\Domain\Common\Total;
use Ucp\Sdk\Enum\OrderLineStatus;

/**
 * One purchased line of an order.
 *
 * The status is derived from the quantity, so a line can never claim `fulfilled` while its
 * quantity says nothing shipped (#273).
 */
final class OrderLineItem
{
    /**
     * @param list<Total> $totals
     */
    public function __construct(
        public readonly string $id,
        public readonly Item $item,
        public readonly OrderQuantity $quantity,
        public readonly array $totals = [],
        public readonly ?string $parentId = null,
    ) {
        if (trim($id) === '') {
            throw new \InvalidArgumentException('An order line needs an id.');
        }
    }

    public function status(): OrderLineStatus
    {
        return $this->quantity->status();
    }
}
