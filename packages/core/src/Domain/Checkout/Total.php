<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Checkout;

/**
 * One entry of `totals` (`common/types/total.json`). Amounts are minor units; discounts are negative.
 * Shared type: a candidate to move into `Domain\Common`.
 */
final readonly class Total
{
    public function __construct(
        public string $type,
        public int $amount,
        public ?string $displayText = null,
    ) {
    }
}
