<?php

declare(strict_types=1);

namespace Ucp\Sdk\Provider;

use Ucp\Sdk\Domain\Checkout\Checkout;
use Ucp\Sdk\Domain\Checkout\PaymentHandlerDescriptor;
use Ucp\Sdk\Domain\Checkout\PaymentInstrument;
use Ucp\Sdk\Domain\Checkout\PaymentOutcome;
use Ucp\Sdk\Kernel\RequestContext;

/**
 * One payment handler a business accepts. It publishes its descriptor on every checkout response
 * (`ucp.payment_handlers`) and processes the instruments that name it.
 *
 * The instrument's credential reaches `process()` exactly as the platform sent it; under AP2 that
 * includes the `payment_mandate` at `credential.token`, which the handler or its PSP verifies.
 */
interface PaymentHandlerInterface
{
    /**
     * The descriptor to publish for this request, or null when the handler is not offered to it.
     */
    public function descriptor(RequestContext $context): ?PaymentHandlerDescriptor;

    public function supports(PaymentInstrument $instrument): bool;

    public function process(Checkout $checkout, PaymentInstrument $instrument, RequestContext $context): PaymentOutcome;
}
