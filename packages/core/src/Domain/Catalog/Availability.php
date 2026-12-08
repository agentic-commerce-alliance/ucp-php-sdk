<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Catalog;

/**
 * Whether a variant can be bought now, and an optional business-specific status such as
 * `in_stock`, `backorder` or `preorder`.
 */
final class Availability
{
    public function __construct(
        public readonly ?bool $available = null,
        public readonly ?string $status = null,
    ) {
    }
}
