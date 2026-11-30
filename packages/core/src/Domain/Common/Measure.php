<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Common;

/**
 * A value in a unit. `$value` is an integer count of the unit's smallest step on 2026-08-25 (the
 * unit's `scale` places the decimal point); 2026-04-08 sent plain numbers, hence `int|float`.
 */
final readonly class Measure
{
    public function __construct(
        public Unit $unit,
        public int|float $value,
    ) {
    }
}
