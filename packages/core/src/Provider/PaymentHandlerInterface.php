<?php

declare(strict_types=1);

namespace Ucp\Sdk\Provider;

use Ucp\Sdk\Domain\Checkout\PaymentHandlerDescriptor;
use Ucp\Sdk\Kernel\RequestContext;

/**
 * One payment handler a business accepts. Its descriptor is published on every checkout response
 * (`ucp.payment_handlers`) and in the business profile.
 *
 * This is all the SDK asks of a handler. Charging the instruments that name it is the checkout
 * provider's job when it completes a checkout; a host that wants the SDK's shape for that implements
 * {@see PaymentProcessorInterface} as well.
 */
interface PaymentHandlerInterface
{
    /**
     * The descriptor to publish for this request, or null when the handler is not offered to it.
     */
    public function descriptor(RequestContext $context): ?PaymentHandlerDescriptor;
}
