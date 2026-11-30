<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Catalog;

/**
 * The value a variant takes on one option ("Color: Red"), or a value a buyer selected when asking
 * for product detail.
 */
final readonly class SelectedOption
{
    public function __construct(
        public string $name,
        public string $label,
        public ?string $id = null,
    ) {
    }
}
