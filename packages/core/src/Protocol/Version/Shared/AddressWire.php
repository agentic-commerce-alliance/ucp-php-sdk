<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol\Version\Shared;

use Ucp\Sdk\Domain\Common\Address;

/**
 * Writes an `Address` as `common/types/postal_address.json`, which every version spells the same way.
 *
 * @internal
 */
final class AddressWire
{
    /**
     * @return array<string, string>
     */
    public static function encode(Address $address): array
    {
        return array_filter([
            'extended_address' => $address->extendedAddress,
            'street_address' => $address->streetAddress,
            'address_locality' => $address->addressLocality,
            'address_region' => $address->addressRegion,
            'address_country' => $address->addressCountry,
            'postal_code' => $address->postalCode,
            'first_name' => $address->firstName,
            'last_name' => $address->lastName,
            'phone_number' => $address->phoneNumber,
            'company' => $address->company,
        ], static fn (?string $value): bool => $value !== null);
    }
}
