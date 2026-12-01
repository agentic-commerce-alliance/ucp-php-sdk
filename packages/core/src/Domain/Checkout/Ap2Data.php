<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Checkout;

/**
 * The `ap2` member of a checkout: `merchant_authorization` on responses, `checkout_mandate` on a
 * complete request. Values are compact serialisations kept byte for byte.
 */
final class Ap2Data
{
    public function __construct(
        public readonly ?string $merchantAuthorization = null,
        public readonly ?string $checkoutMandate = null,
    ) {
    }
}
