<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Catalog;

/**
 * A price bound for catalog filtering, in minor units.
 */
final readonly class PriceFilter
{
    public function __construct(
        public ?int $min = null,
        public ?int $max = null,
    ) {
    }
}
