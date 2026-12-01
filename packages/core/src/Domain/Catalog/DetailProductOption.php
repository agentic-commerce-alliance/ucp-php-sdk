<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Catalog;

/**
 * An option in a product detail response, whose values say which choices remain open.
 */
final class DetailProductOption
{
    /**
     * @param non-empty-list<DetailOptionValue> $values
     */
    public function __construct(
        public readonly string $name,
        public readonly array $values,
    ) {
    }
}
