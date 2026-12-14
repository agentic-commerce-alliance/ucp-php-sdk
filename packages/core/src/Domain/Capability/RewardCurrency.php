<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Capability;

/**
 * The unit of value a loyalty program awards (`loyalty.json#/$defs/reward_currency`).
 */
final class RewardCurrency
{
    public function __construct(
        public readonly string $name,
        public readonly string $code,
        public readonly int $decimalPlaces = 0,
    ) {
        if (trim($name) === '' || trim($code) === '') {
            throw new \InvalidArgumentException('A reward currency needs a name and a code.');
        }

        if ($decimalPlaces < 0) {
            throw new \InvalidArgumentException('Decimal places cannot be negative.');
        }
    }
}
