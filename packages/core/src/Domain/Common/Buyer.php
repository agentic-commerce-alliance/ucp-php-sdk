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
final class Buyer
{
    /**
     * @param array<string, mixed> $extensions
     */
    public function __construct(
        public readonly ?string $firstName = null,
        public readonly ?string $lastName = null,
        public readonly ?string $email = null,
        public readonly ?string $phoneNumber = null,
        public readonly array $extensions = [],
        public readonly ?BuyerConsent $consent = null,
    ) {
    }
}
