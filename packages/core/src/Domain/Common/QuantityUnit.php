<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Common;

/**
 * How a line item is counted: its unit and the step a buyer can add or remove at a time.
 */
final class QuantityUnit
{
    public function __construct(
        public readonly Unit $unit,
        public readonly int $increment = 1,
    ) {
        if ($increment < 1) {
            throw new \InvalidArgumentException('A quantity increment is at least 1.');
        }
    }
}
