<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Catalog;

/**
 * Narrows a catalog search, lookup or product request. Businesses may accept more filters than
 * the spec names; those arrive in `$extensions` unchanged.
 */
final class SearchFilters
{
    /**
     * @param list<string>         $categories
     * @param array<string, mixed> $extensions
     */
    public function __construct(
        public readonly array $categories = [],
        public readonly ?PriceFilter $price = null,
        public readonly array $extensions = [],
    ) {
    }
}
