<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Catalog;

/**
 * Whether a variant can be bought now, and an optional business-specific status such as
 * `in_stock`, `backorder` or `preorder`.
 */
final readonly class Availability
{
    public function __construct(
        public ?bool $available = null,
        public ?string $status = null,
    ) {
    }
}
