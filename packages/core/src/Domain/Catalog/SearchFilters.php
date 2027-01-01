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
     * @param list<string>         $condition  variant condition labels, of which a variant must have at least one; a variant
     *                                         without any does not match. The next UCP version defines it. A `condition`
     *                                         that is not a list of labels stays in `$extensions`.
     */
    public function __construct(
        public readonly array $categories = [],
        public readonly ?PriceFilter $price = null,
        public readonly array $extensions = [],
        public readonly array $condition = [],
    ) {
    }
}
