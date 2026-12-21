<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Catalog;

/**
 * The seller of a variant, when a marketplace business sells on behalf of others.
 */
final class Seller
{
    /**
     * @param list<\Ucp\Sdk\Domain\Common\Link> $links
     */
    public function __construct(
        public readonly ?string $name = null,
        public readonly array $links = [],
    ) {
    }
}
