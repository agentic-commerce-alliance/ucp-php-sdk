<?php

declare(strict_types=1);

namespace Ucp\Sdk\Provider;

use Ucp\Sdk\Domain\Checkout\Checkout;
use Ucp\Sdk\Domain\Checkout\PaymentInstrument;
use Ucp\Sdk\Domain\Checkout\PaymentOutcome;
use Ucp\Sdk\Kernel\RequestContext;

/**
 * A payment handler that also processes the instruments naming it. Optional: the SDK itself never
 * calls `process()`. A checkout provider that charges through its handlers picks the ones
 * implementing this interface out of the tagged `PaymentHandlerInterface` services when it completes
 * a checkout; a host whose platform charges elsewhere implements `PaymentHandlerInterface` only.
 *
 * The instrument's credential reaches `process()` exactly as the platform sent it; under AP2 that
 * includes the `payment_mandate` at `credential.token`, which the handler or its PSP verifies.
 */
interface PaymentProcessorInterface extends PaymentHandlerInterface
{
    public function supports(PaymentInstrument $instrument): bool;

    public function process(Checkout $checkout, PaymentInstrument $instrument, RequestContext $context): PaymentOutcome;
}
