<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Common;

/**
 * The price of one reference quantity (for example 2.50 EUR per 100 g), so buyers can compare
 * packs of different sizes. `$price` is the price of `$measure`; `$reference` is the size it is
 * quoted against.
 */
final readonly class UnitPrice
{
    public function __construct(
        public Money $price,
        public Measure $measure,
        public Measure $reference,
    ) {
    }
}
