<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Capability;

/**
 * A physical business location (`types/location.json`). Schedule values keep their wire shape
 * (`daily_hour`, `exception_hour`) because they are open for extension; `$timezone` is required
 * whenever either list is present.
 */
final readonly class Location
{
    /**
     * @param array<string, mixed>               $address       a `postal_address`
     * @param array<string, string>              $amenities     reverse-domain amenity id to buyer-facing description
     * @param list<array<string, mixed>>         $hours         `daily_hour` entries
     * @param list<array<string, mixed>>         $exceptionHours `exception_hour` entries
     * @param array<string, mixed>               $extensions    additional members, passed through verbatim
     */
    public function __construct(
        public string $id,
        public string $name,
        public array $address = [],
        public ?GeoPoint $geo = null,
        public array $amenities = [],
        public array $hours = [],
        public array $exceptionHours = [],
        public ?string $timezone = null,
        public array $extensions = [],
    ) {
        if (trim($id) === '' || trim($name) === '') {
            throw new \InvalidArgumentException('A location needs an id and a name.');
        }

        if (($hours !== [] || $exceptionHours !== []) && ($timezone === null || $timezone === '')) {
            throw new \InvalidArgumentException('A location with opening hours needs a timezone.');
        }
    }
}
