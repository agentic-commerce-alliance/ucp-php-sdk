<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Common;

/**
 * The person buying (`buyer.json`), on a cart or a checkout. Every member is optional; members the
 * platform sent that this type does not model are kept in `$extensions` (the schema allows
 * additional properties) so a capability that extends the buyer can still read them.
 *
 * `$consent` is `buyer.consent` of the `dev.ucp.shopping.buyer_consent` capability. The checkout
 * codec reads and writes it; the cart codec leaves `buyer.consent` in `$extensions` as sent.
 */
final readonly class Buyer
{
    /**
     * @param array<string, mixed> $extensions
     */
    public function __construct(
        public ?string $firstName = null,
        public ?string $lastName = null,
        public ?string $email = null,
        public ?string $phoneNumber = null,
        public array $extensions = [],
        public ?BuyerConsent $consent = null,
    ) {
    }
}
