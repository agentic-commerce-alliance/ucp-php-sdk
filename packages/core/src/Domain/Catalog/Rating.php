<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Catalog;

/**
 * An aggregate rating: `$value` on a scale from `$scaleMin` to `$scaleMax`, from `$count` reviews.
 */
final class Rating
{
    public function __construct(
        public readonly int|float $value,
        public readonly int|float $scaleMax,
        public readonly int|float $scaleMin = 1,
        public readonly ?int $count = null,
    ) {
        if ($value < 0 || $scaleMin < 0 || $scaleMax < 1) {
            throw new \InvalidArgumentException('A rating needs a non-negative value and a scale maximum of at least 1.');
        }

        if ($count !== null && $count < 0) {
            throw new \InvalidArgumentException('A rating count cannot be negative.');
        }
    }
}
