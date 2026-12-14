<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Common;

/**
 * A breakdown line inside a `Total`, for example one tax rate inside the tax total.
 */
final class TotalLine
{
    public function __construct(
        public readonly string $displayText,
        public readonly int $amount,
    ) {
    }
}
