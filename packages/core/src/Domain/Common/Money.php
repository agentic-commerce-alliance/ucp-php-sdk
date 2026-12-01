<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Common;

/**
 * A price: an amount in the currency's minor units (cents for EUR) and its ISO 4217 code.
 *
 * Mirrors `common/types/price.json`. Totals use signed integers and live in `Total`; a price is
 * never negative.
 */
final class Money
{
    public function __construct(
        public readonly int $amount,
        public readonly string $currency,
    ) {
        if ($amount < 0) {
            throw new \InvalidArgumentException('A price amount is a non-negative number of minor units.');
        }

        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw new \InvalidArgumentException(sprintf('"%s" is not an upper-case ISO 4217 currency code.', $currency));
        }
    }
}
