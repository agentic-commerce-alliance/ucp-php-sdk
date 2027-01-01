<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Cart;

/**
 * How much of an applied discount landed on one part of the cart, addressed by a JSONPath such
 * as `$.line_items[0]`.
 */
final class DiscountAllocation
{
    public function __construct(
        public readonly string $path,
        public readonly int $amount,
    ) {
    }
}
