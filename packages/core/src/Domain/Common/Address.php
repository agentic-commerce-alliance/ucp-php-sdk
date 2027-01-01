<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Common;

/**
 * A postal address as `common/types/postal_address.json` spells it.
 */
final class Address
{
    /**
     * @param string|null $company company or organization at the address; the next UCP version defines it, and both released
     *                             versions allow it
     */
    public function __construct(
        public readonly ?string $streetAddress = null,
        public readonly ?string $extendedAddress = null,
        public readonly ?string $addressLocality = null,
        public readonly ?string $addressRegion = null,
        public readonly ?string $addressCountry = null,
        public readonly ?string $postalCode = null,
        public readonly ?string $firstName = null,
        public readonly ?string $lastName = null,
        public readonly ?string $phoneNumber = null,
        public readonly ?string $company = null,
    ) {
    }
}
