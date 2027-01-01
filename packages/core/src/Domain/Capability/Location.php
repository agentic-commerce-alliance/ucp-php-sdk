<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Capability;

use Ucp\Sdk\Domain\Common\Address;
use Ucp\Sdk\Domain\Common\Media;

/**
 * A physical business location (`types/location.json`). `$timezone` is required whenever `$hours`
 * or `$exceptionHours` is not empty; both are interpreted in it.
 */
final class Location
{
    /**
     * @param array<string, string> $amenities      reverse-domain amenity id to buyer-facing description
     * @param list<DailyHour>       $hours          weekly opening intervals
     * @param list<ExceptionHour>   $exceptionHours date-specific intervals and closures
     * @param array<string, mixed>  $extensions     additional members, passed through verbatim
     * @param list<Media>           $media          images, logos or banners, the featured one first; the next UCP version
     *                                              defines it, and 2026-08-25 allows it
     */
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly ?Address $address = null,
        public readonly ?GeoPoint $geo = null,
        public readonly array $amenities = [],
        public readonly array $hours = [],
        public readonly array $exceptionHours = [],
        public readonly ?string $timezone = null,
        public readonly array $extensions = [],
        public readonly array $media = [],
    ) {
        if (trim($id) === '' || trim($name) === '') {
            throw new \InvalidArgumentException('A location needs an id and a name.');
        }

        if (($hours !== [] || $exceptionHours !== []) && ($timezone === null || $timezone === '')) {
            throw new \InvalidArgumentException('A location with opening hours needs a timezone.');
        }
    }
}
