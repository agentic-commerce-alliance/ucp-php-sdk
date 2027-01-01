<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Common;

/**
 * A value in a unit. `$value` is an integer count of the unit's smallest step on 2026-08-25 (the
 * unit's `scale` places the decimal point); 2026-04-08 sent plain numbers, hence `int|float`.
 */
final class Measure
{
    public function __construct(
        public readonly Unit $unit,
        public readonly int $value,
    ) {
    }
}
