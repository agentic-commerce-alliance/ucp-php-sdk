<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Catalog;

/**
 * An axis along which variants differ, such as Size or Color, with every value it offers.
 */
final class ProductOption
{
    /**
     * @param non-empty-list<OptionValue> $values
     */
    public function __construct(
        public readonly string $name,
        public readonly array $values,
    ) {
    }
}
