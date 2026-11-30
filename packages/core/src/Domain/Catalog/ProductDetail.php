<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Catalog;

/**
 * The answer to `get_product`: the product, the options the buyer selected and, per option, which
 * values are still available.
 */
final readonly class ProductDetail
{
    /**
     * @param list<SelectedOption>      $selected
     * @param list<DetailProductOption> $options
     */
    public function __construct(
        public Product $product,
        public array $selected = [],
        public array $options = [],
    ) {
    }
}
