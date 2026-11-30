<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Common;

/**
 * A postal address as `common/types/postal_address.json` spells it.
 */
final readonly class Address
{
    public function __construct(
        public ?string $streetAddress = null,
        public ?string $extendedAddress = null,
        public ?string $addressLocality = null,
        public ?string $addressRegion = null,
        public ?string $addressCountry = null,
        public ?string $postalCode = null,
        public ?string $firstName = null,
        public ?string $lastName = null,
        public ?string $phoneNumber = null,
    ) {
    }
}
