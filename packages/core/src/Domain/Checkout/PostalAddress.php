<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Checkout;

/**
 * `common/types/postal_address.json`. Shared type: a candidate to move into `Domain\Common`.
 */
final readonly class PostalAddress
{
    public function __construct(
        public ?string $extendedAddress = null,
        public ?string $streetAddress = null,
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
