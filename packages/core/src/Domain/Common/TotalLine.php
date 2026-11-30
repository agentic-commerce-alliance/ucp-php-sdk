<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Common;

/**
 * A breakdown line inside a `Total`, for example one tax rate inside the tax total.
 */
final readonly class TotalLine
{
    public function __construct(
        public string $displayText,
        public int $amount,
    ) {
    }
}
