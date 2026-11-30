<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Checkout;

/**
 * `shopping/types/buyer.json`. Shared type: a candidate to move into `Domain\Common`.
 */
final readonly class Buyer
{
    /**
     * @param array<string, mixed> $extra further members the schema permits (`additionalProperties: true`)
     */
    public function __construct(
        public ?string $firstName = null,
        public ?string $lastName = null,
        public ?string $email = null,
        public ?string $phoneNumber = null,
        public ?BuyerConsent $consent = null,
        public array $extra = [],
    ) {
    }
}
