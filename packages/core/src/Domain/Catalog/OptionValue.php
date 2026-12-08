<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Catalog;

/**
 * One value of a product option (the "Red" of "Color").
 */
final class OptionValue
{
    public function __construct(
        public readonly string $label,
        public readonly ?string $id = null,
    ) {
    }
}
