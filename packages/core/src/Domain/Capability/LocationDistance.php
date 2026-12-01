<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Capability;

/**
 * The explicit-center, inclusive-radius predicate of `types/location_distance.json`. The
 * provider must honour `$maxMeters` exactly or reject the request; clamping it is forbidden.
 */
final class LocationDistance
{
    public function __construct(
        public readonly GeoPoint $center,
        public readonly float $maxMeters,
    ) {
        if ($maxMeters < 0.0) {
            throw new \InvalidArgumentException('The maximum distance cannot be negative.');
        }
    }
}
