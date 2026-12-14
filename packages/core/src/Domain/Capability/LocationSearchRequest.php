<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Capability;

use Ucp\Sdk\Domain\Common\Context;
use Ucp\Sdk\Domain\Common\Signals;

/**
 * `search_request` of `location_search.json`. `distance`, `serves` and every `filters` predicate
 * combine with AND; `query` never relaxes them.
 */
final class LocationSearchRequest
{
    /**
     * @param array<string, mixed>|null $serves     `types/location_serves.json` (point and/or address)
     * @param array<string, mixed>      $filters    `types/location_filter.json`
     * @param string|null               $cursor     opaque pagination cursor
     * @param int|null                  $limit      requested page size
     */
    public function __construct(
        public readonly ?string $query = null,
        public readonly ?Context $context = null,
        public readonly ?Signals $signals = null,
        public readonly ?LocationDistance $distance = null,
        public readonly ?array $serves = null,
        public readonly array $filters = [],
        public readonly ?string $cursor = null,
        public readonly ?int $limit = null,
    ) {
        if ($limit !== null && $limit < 1) {
            throw new \InvalidArgumentException('A page limit must be at least 1.');
        }
    }
}
