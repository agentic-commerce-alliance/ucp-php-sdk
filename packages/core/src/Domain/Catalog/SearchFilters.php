<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Catalog;

/**
 * Narrows a catalog search, lookup or product request. Businesses may accept more filters than
 * the spec names; those arrive in `$extensions` unchanged.
 */
final readonly class SearchFilters
{
    /**
     * @param list<string>         $categories
     * @param array<string, mixed> $extensions
     */
    public function __construct(
        public array $categories = [],
        public ?PriceFilter $price = null,
        public array $extensions = [],
    ) {
    }
}
