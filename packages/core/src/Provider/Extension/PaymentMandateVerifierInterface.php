<?php

declare(strict_types=1);

namespace Ucp\Sdk\Provider\Extension;

use Ucp\Sdk\Domain\Security\MandateVerificationResult;
use Ucp\Sdk\Kernel\RequestContext;

/**
 * Optional business-side check of an AP2 `payment_mandate` (the SD-JWT at
 * `payment.instruments[*].credential.token`). The UCP spec leaves this to the payment handler or its
 * PSP, so the SDK only calls it when one is configured. The mandate is never altered either way.
 */
interface PaymentMandateVerifierInterface
{
    /**
     * @param array<array-key, mixed> $checkout wire form of the stored session the mandate must correlate with
     */
    public function verify(string $paymentMandate, array $checkout, RequestContext $context): MandateVerificationResult;
}
