<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Capability;

/**
 * `serves` of a location search or lookup (`common/types/location_serves.json`): the place the
 * buyer needs served, given as exactly one of a point, an area, or a single reverse-domain
 * extension member, which arrives in `$extensions` unchanged.
 */
final class LocationServes
{
    /**
     * @param array<string, mixed> $extensions at most one member, keyed by a reverse-domain name
     */
    public function __construct(
        public readonly ?GeoPoint $point = null,
        public readonly ?Locality $address = null,
        public readonly array $extensions = [],
    ) {
        if (count(array_filter([$point, $address])) + count($extensions) !== 1) {
            throw new \InvalidArgumentException('serves needs exactly one of point, address or one extension member.');
        }

        if ($address !== null && self::isBlank($address->addressCountry) && self::isBlank($address->addressRegion) && self::isBlank($address->postalCode)) {
            throw new \InvalidArgumentException('serves.address needs an address_country, address_region or postal_code.');
        }
    }

    private static function isBlank(?string $value): bool
    {
        return $value === null || $value === '';
    }
}
