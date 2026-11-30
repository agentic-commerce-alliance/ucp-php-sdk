<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Order;

use Ucp\Sdk\Domain\Common\JsonObject;

/**
 * The purchased item on an order line (`item.json`).
 */
final readonly class OrderItem
{
    /**
     * @param int             $price        unit price in ISO 4217 minor units
     * @param JsonObject|null $quantityUnit sale basis when it is not whole items (`quantity_unit`, 2026-08-25 only)
     */
    public function __construct(
        public string $id,
        public string $title,
        public int $price,
        public ?string $imageUrl = null,
        public ?JsonObject $quantityUnit = null,
    ) {
        if (trim($id) === '') {
            throw new \InvalidArgumentException('An order item needs an id.');
        }

        if ($price < 0) {
            throw new \InvalidArgumentException('An order item price cannot be negative.');
        }
    }
}
