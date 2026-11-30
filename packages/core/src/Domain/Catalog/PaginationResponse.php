<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Catalog;

/**
 * Describes the page that came back. A next page needs a cursor to ask for it.
 */
final readonly class PaginationResponse
{
    public function __construct(
        public bool $hasNextPage,
        public ?string $cursor = null,
        public ?int $totalCount = null,
    ) {
        if ($hasNextPage && ($cursor === null || $cursor === '')) {
            throw new \InvalidArgumentException('A response with a next page needs a cursor.');
        }
    }
}
