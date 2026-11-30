<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Order;

/**
 * One entry of a totals list (`total.json`): `subtotal`, `discount`, `tax`, `total`, ...
 */
final readonly class OrderTotal
{
    /**
     * @param int $amount signed minor units; discounts are negative
     */
    public function __construct(
        public string $type,
        public int $amount,
        public ?string $displayText = null,
    ) {
        if (trim($type) === '') {
            throw new \InvalidArgumentException('An order total needs a type.');
        }
    }
}
