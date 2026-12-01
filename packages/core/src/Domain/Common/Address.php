<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Common;

/**
 * A postal address as `common/types/postal_address.json` spells it.
 */
final class Address
{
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
    ) {
    }
}
