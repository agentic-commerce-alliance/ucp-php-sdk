<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Catalog;

/**
 * Asks for one page of results: an opaque cursor from the previous page and a page size.
 */
final class PaginationRequest
{
    public function __construct(
        public readonly ?string $cursor = null,
        public readonly ?int $limit = null,
    ) {
        if ($limit !== null && $limit < 1) {
            throw new \InvalidArgumentException('A page limit is at least 1.');
        }
    }
}
