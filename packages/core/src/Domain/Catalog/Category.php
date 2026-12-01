<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Catalog;

/**
 * A product category: the label or taxonomy id, and the taxonomy it comes from (`google_product_category`,
 * `shopify`, a merchant tree).
 */
final class Category
{
    public function __construct(
        public readonly string $value,
        public readonly ?string $taxonomy = null,
    ) {
    }
}
