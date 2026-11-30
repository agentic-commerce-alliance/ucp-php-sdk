<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Catalog;

use Ucp\Sdk\Domain\Common\Actions;
use Ucp\Sdk\Domain\Common\Message;
use Ucp\Sdk\Domain\Common\Policy;

/**
 * The answer to `get_product`: the product, the options the buyer selected and, per option, which
 * values are still available. `$policies` and `$actions` are 2026-08-25 only.
 */
final readonly class ProductDetail
{
    /**
     * @param list<SelectedOption>      $selected
     * @param list<DetailProductOption> $options
     * @param list<Message>             $messages
     * @param list<Policy>              $policies
     */
    public function __construct(
        public Product $product,
        public array $selected = [],
        public array $options = [],
        public array $messages = [],
        public array $policies = [],
        public ?Actions $actions = null,
    ) {
    }
}
