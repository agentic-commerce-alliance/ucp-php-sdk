<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Capability;

/**
 * `filters` of a location search or lookup (`common/types/location_filter.json`). Every predicate
 * combines with AND. Businesses may accept more filters than the spec names; those arrive in
 * `$extensions` unchanged.
 */
final class LocationFilter
{
    /**
     * @param string|null          $openAt     `hours.open_at`, the RFC 3339 instant (with `Z` or an offset) matching locations must be open at
     * @param list<string>         $amenities  amenity ids that must all be keys of the location's `amenities`
     * @param list<string>         $items      item ids the business must currently be able to provide at the location
     * @param array<string, mixed> $extensions
     */
    public function __construct(
        public readonly ?string $openAt = null,
        public readonly array $amenities = [],
        public readonly array $items = [],
        public readonly array $extensions = [],
    ) {
    }
}
