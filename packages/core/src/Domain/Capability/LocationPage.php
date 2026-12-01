<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Capability;

/**
 * `pagination.json#/$defs/response`: `cursor` must be present whenever `has_next_page` is true.
 */
final class LocationPage
{
    public function __construct(
        public readonly bool $hasNextPage,
        public readonly ?string $cursor = null,
        public readonly ?int $totalCount = null,
    ) {
        if ($hasNextPage && ($cursor === null || $cursor === '')) {
            throw new \InvalidArgumentException('A page with a next page needs a cursor.');
        }

        if ($totalCount !== null && $totalCount < 0) {
            throw new \InvalidArgumentException('A total count cannot be negative.');
        }
    }
}
