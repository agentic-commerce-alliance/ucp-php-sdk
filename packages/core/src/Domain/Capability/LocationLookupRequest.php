<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Capability;

/**
 * `lookup_request` of `location_lookup.json`. The Business resolves and deduplicates `$ids`
 * before applying `distance`, `serves` and `filters`, which combine with AND.
 */
final class LocationLookupRequest
{
    /**
     * @param list<string>              $ids     canonical `Location.id` values, optionally aliases
     * @param array<string, mixed>      $context
     * @param array<string, mixed>      $signals
     * @param array<string, mixed>|null $serves
     * @param array<string, mixed>      $filters
     */
    public function __construct(
        public readonly array $ids,
        public readonly array $context = [],
        public readonly array $signals = [],
        public readonly ?LocationDistance $distance = null,
        public readonly ?array $serves = null,
        public readonly array $filters = [],
    ) {
        if ($ids === []) {
            throw new \InvalidArgumentException('A lookup needs at least one id.');
        }
    }
}
