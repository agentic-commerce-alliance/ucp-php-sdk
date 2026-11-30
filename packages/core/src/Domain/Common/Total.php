<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Common;

/**
 * One entry of a totals array. `$type` is `subtotal`, `items_discount`, `discount`,
 * `fulfillment`, `tax`, `fee`, `total` or a business-specific value (which then needs
 * `$displayText`). `$amount` is signed minor units: discounts are negative.
 */
final readonly class Total
{
    /**
     * @param list<TotalLine> $lines
     */
    public function __construct(
        public string $type,
        public int $amount,
        public ?string $displayText = null,
        public array $lines = [],
    ) {
        if (trim($type) === '') {
            throw new \InvalidArgumentException('A total needs a type.');
        }
    }
}
