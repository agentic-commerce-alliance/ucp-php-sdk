<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Checkout;

/**
 * The `payment` member of a checkout: the instruments the platform sends, and, with the
 * `dev.ucp.common.payment.terms` capability, the terms offered and the one selected.
 */
final readonly class Payment
{
    /**
     * @param list<PaymentInstrument> $instruments
     * @param list<PaymentTerm>       $terms
     */
    public function __construct(
        public array $instruments = [],
        public array $terms = [],
        public ?string $selectedTermId = null,
    ) {
    }
}
