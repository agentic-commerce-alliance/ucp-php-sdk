<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Catalog;

/**
 * The value a variant takes on one option ("Color: Red"), or a value a buyer selected when asking
 * for product detail.
 */
final class SelectedOption
{
    public function __construct(
        public readonly string $name,
        public readonly string $label,
        public readonly ?string $id = null,
    ) {
    }
}
