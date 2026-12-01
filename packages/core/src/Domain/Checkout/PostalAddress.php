<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Checkout;

/**
 * `common/types/postal_address.json`. Shared type: a candidate to move into `Domain\Common`.
 */
final class PostalAddress
{
    public function __construct(
        public readonly ?string $extendedAddress = null,
        public readonly ?string $streetAddress = null,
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
