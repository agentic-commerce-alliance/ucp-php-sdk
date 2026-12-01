<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol\Version\Checkout;

/**
 * What differs between the checkout wire shapes of the supported spec versions.
 */
final class CheckoutWireStyle
{
    /**
     * @param bool $richConsent  `buyer.consent` is a map of reverse-DNS purposes (2026-08-25), not four booleans
     * @param bool $actions      `actions` and `policies` exist on the checkout
     * @param bool $terms        `payment.terms` and `payment.selected_term_id` exist
     * @param bool $splitPayments instruments carry an `amount`
     */
    public function __construct(
        public readonly bool $richConsent,
        public readonly bool $actions,
        public readonly bool $terms,
        public readonly bool $splitPayments,
    ) {
    }

    public static function v20260825(): self
    {
        return new self(true, true, true, true);
    }

    public static function v20260408(): self
    {
        return new self(false, false, false, false);
    }
}
