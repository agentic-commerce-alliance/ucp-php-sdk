<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Catalog;

/**
 * One value of a product option (the "Red" of "Color").
 */
final readonly class OptionValue
{
    public function __construct(
        public string $label,
        public ?string $id = null,
    ) {
    }
}
