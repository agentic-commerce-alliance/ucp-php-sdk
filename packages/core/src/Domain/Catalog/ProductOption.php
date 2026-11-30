<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Catalog;

/**
 * An axis along which variants differ, such as Size or Color, with every value it offers.
 */
final readonly class ProductOption
{
    /**
     * @param non-empty-list<OptionValue> $values
     */
    public function __construct(
        public string $name,
        public array $values,
    ) {
    }
}
