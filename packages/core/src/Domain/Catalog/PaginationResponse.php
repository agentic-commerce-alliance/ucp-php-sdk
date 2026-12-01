<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Catalog;

/**
 * Describes the page that came back. A next page needs a cursor to ask for it.
 */
final class PaginationResponse
{
    public function __construct(
        public readonly bool $hasNextPage,
        public readonly ?string $cursor = null,
        public readonly ?int $totalCount = null,
    ) {
        if ($hasNextPage && ($cursor === null || $cursor === '')) {
            throw new \InvalidArgumentException('A response with a next page needs a cursor.');
        }
    }
}
