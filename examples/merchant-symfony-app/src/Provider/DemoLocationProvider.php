<?php

declare(strict_types=1);

namespace Ucp\Example\Merchant\Provider;

use Ucp\Sdk\Domain\Capability\DailyHour;
use Ucp\Sdk\Domain\Capability\DayOfWeek;
use Ucp\Sdk\Domain\Capability\ExceptionHour;
use Ucp\Sdk\Domain\Capability\GeoPoint;
use Ucp\Sdk\Domain\Capability\Location;
use Ucp\Sdk\Domain\Capability\LocationLookupRequest;
use Ucp\Sdk\Domain\Capability\LocationLookupResult;
use Ucp\Sdk\Domain\Capability\LocationMatch;
use Ucp\Sdk\Domain\Capability\LocationSearchRequest;
use Ucp\Sdk\Domain\Capability\LocationSearchResult;
use Ucp\Sdk\Domain\Common\Address;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Provider\LocationProviderInterface;

final class DemoLocationProvider implements LocationProviderInterface
{
    public function search(LocationSearchRequest $request, RequestContext $context): LocationSearchResult
    {
        $needle = $request->query !== null ? strtolower(trim($request->query)) : '';
        $matched = [];

        foreach ($this->stores() as $store) {
            $locality = $store->address->addressLocality ?? '';

            if ($needle !== '' && ! str_contains(strtolower($store->name . ' ' . $locality), $needle)) {
                continue;
            }

            $matched[] = $store;
        }

        return new LocationSearchResult(array_slice($matched, 0, max(1, $request->limit ?? 20)));
    }

    public function lookup(LocationLookupRequest $request, RequestContext $context): LocationLookupResult
    {
        $storesById = [];

        foreach ($this->stores() as $store) {
            $storesById[$store->id] = $store;
        }

        $matches = [];

        foreach ($request->ids as $identifier) {
            if (isset($storesById[$identifier])) {
                $matches[] = new LocationMatch($storesById[$identifier], [$identifier]);
            }
        }

        return new LocationLookupResult($matches);
    }

    /**
     * @return list<Location>
     */
    private function stores(): array
    {
        $hours = [
            new DailyHour(DayOfWeek::Monday, '09:00', '19:00'),
            new DailyHour(DayOfWeek::Tuesday, '09:00', '19:00'),
            new DailyHour(DayOfWeek::Wednesday, '09:00', '19:00'),
            new DailyHour(DayOfWeek::Thursday, '09:00', '20:00'),
            new DailyHour(DayOfWeek::Friday, '09:00', '20:00'),
            new DailyHour(DayOfWeek::Saturday, '10:00', '18:00'),
        ];
        $holidays = [new ExceptionHour('2026-12-25', '2026-12-26', title: 'Christmas')];

        return [
            new Location(
                'loc-berlin',
                'Alpine Gear Berlin Mitte Flagship',
                new Address(streetAddress: 'Friedrichstrasse 120', addressLocality: 'Berlin', addressCountry: 'DE', postalCode: '10117'),
                new GeoPoint(52.52437, 13.38886),
                ['dev.ucp.amenity.pickup' => 'In-store pickup desk'],
                $hours,
                $holidays,
                'Europe/Berlin',
            ),
            new Location(
                'loc-munich',
                'Alpine Gear Munich Marienplatz',
                new Address(streetAddress: 'Kaufingerstrasse 15', addressLocality: 'Munich', addressCountry: 'DE', postalCode: '80331'),
                new GeoPoint(48.13715, 11.57612),
                ['dev.ucp.amenity.pickup' => 'Express pickup locker'],
                $hours,
                $holidays,
                'Europe/Berlin',
            ),
        ];
    }
}
