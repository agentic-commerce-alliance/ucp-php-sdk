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
final readonly class OrderLineItem
{
    /**
     * @param list<Total> $totals
     */
    public function __construct(
        public string $id,
        public Item $item,
        public OrderQuantity $quantity,
        public array $totals = [],
        public ?string $parentId = null,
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
