<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Catalog;

use Ucp\Sdk\Domain\Common\Actions;
use Ucp\Sdk\Domain\Common\Message;
use Ucp\Sdk\Domain\Common\Policy;

/**
 * The answer to `search_catalog`. `$policies` and `$actions` are 2026-08-25 only; the 2026-04-08
 * codec leaves them out.
 */
final readonly class CatalogSearchResult
{
    /**
     * @param list<Product> $products
     * @param list<Message> $messages
     * @param list<Policy>  $policies
     */
    public function __construct(
        public array $products,
        public ?PaginationResponse $pagination = null,
        public array $messages = [],
        public array $policies = [],
        public ?Actions $actions = null,
    ) {
    }
}
