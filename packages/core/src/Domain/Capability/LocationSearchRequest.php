<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Capability;

/**
 * `search_request` of `location_search.json`. `distance`, `serves` and every `filters` predicate
 * combine with AND; `query` never relaxes them.
 */
final readonly class LocationSearchRequest
{
    /**
     * @param array<string, mixed>      $context    `types/context.json`
     * @param array<string, mixed>      $signals    `types/signals.json`
     * @param array<string, mixed>|null $serves     `types/location_serves.json` (point and/or address)
     * @param array<string, mixed>      $filters    `types/location_filter.json`
     * @param string|null               $cursor     opaque pagination cursor
     * @param int|null                  $limit      requested page size
     */
    public function __construct(
        public ?string $query = null,
        public array $context = [],
        public array $signals = [],
        public ?LocationDistance $distance = null,
        public ?array $serves = null,
        public array $filters = [],
        public ?string $cursor = null,
        public ?int $limit = null,
    ) {
        if ($limit !== null && $limit < 1) {
            throw new \InvalidArgumentException('A page limit must be at least 1.');
        }
    }
}
