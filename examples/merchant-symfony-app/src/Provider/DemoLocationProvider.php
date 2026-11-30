<?php

declare(strict_types=1);

namespace Ucp\Example\Merchant\Provider;

use Ucp\Sdk\Domain\Capability\GeoPoint;
use Ucp\Sdk\Domain\Capability\Location;
use Ucp\Sdk\Domain\Capability\LocationLookupRequest;
use Ucp\Sdk\Domain\Capability\LocationLookupResult;
use Ucp\Sdk\Domain\Capability\LocationMatch;
use Ucp\Sdk\Domain\Capability\LocationSearchRequest;
use Ucp\Sdk\Domain\Capability\LocationSearchResult;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Provider\LocationProviderInterface;

final readonly class DemoLocationProvider implements LocationProviderInterface
{
    public function search(LocationSearchRequest $request, RequestContext $context): LocationSearchResult
    {
        $needle = $request->query !== null ? strtolower(trim($request->query)) : '';
        $matched = [];

        foreach ($this->stores() as $store) {
            $locality = is_string($store->address['address_locality'] ?? null) ? $store->address['address_locality'] : '';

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
            ['day' => 'monday', 'opens' => '09:00', 'closes' => '19:00'],
            ['day' => 'tuesday', 'opens' => '09:00', 'closes' => '19:00'],
            ['day' => 'wednesday', 'opens' => '09:00', 'closes' => '19:00'],
            ['day' => 'thursday', 'opens' => '09:00', 'closes' => '20:00'],
            ['day' => 'friday', 'opens' => '09:00', 'closes' => '20:00'],
            ['day' => 'saturday', 'opens' => '10:00', 'closes' => '18:00'],
        ];

        return [
            new Location(
                'loc-berlin',
                'Alpine Gear Berlin Mitte Flagship',
                [
                    'street_address' => 'Friedrichstrasse 120',
                    'address_locality' => 'Berlin',
                    'postal_code' => '10117',
                    'address_country' => 'DE',
                ],
                new GeoPoint(52.52437, 13.38886),
                ['dev.ucp.amenity.pickup' => 'In-store pickup desk'],
                $hours,
                [],
                'Europe/Berlin',
            ),
            new Location(
                'loc-munich',
                'Alpine Gear Munich Marienplatz',
                [
                    'street_address' => 'Kaufingerstrasse 15',
                    'address_locality' => 'Munich',
                    'postal_code' => '80331',
                    'address_country' => 'DE',
                ],
                new GeoPoint(48.13715, 11.57612),
                ['dev.ucp.amenity.pickup' => 'Express pickup locker'],
                $hours,
                [],
                'Europe/Berlin',
            ),
        ];
    }
}
