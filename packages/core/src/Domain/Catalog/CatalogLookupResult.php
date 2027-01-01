<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Catalog;

use Ucp\Sdk\Domain\Common\Actions;
use Ucp\Sdk\Domain\Common\Message;
use Ucp\Sdk\Domain\Common\Policy;

/**
 * The answer to `lookup_catalog`. Every variant of every product must carry `$inputs`. Products
 * for ids the business does not know are left out; a message may say why.
 */
final class CatalogLookupResult
{
    /**
     * @param list<Product> $products
     * @param list<Message> $messages
     * @param list<Policy>  $policies
     */
    public function __construct(
        public readonly array $products,
        public readonly array $messages = [],
        public readonly array $policies = [],
        public readonly ?Actions $actions = null,
    ) {
    }
}
