<?php

declare(strict_types=1);

namespace Ucp\Sdk\Kernel;

use Ucp\Sdk\Domain\Common\JsonObject;

/**
 * Where the response envelope gets `ucp.payment_handlers` when negotiation has not already put the
 * negotiated set on the request context.
 */
interface PaymentHandlerSourceInterface
{
    public function handlersFor(RequestContext $context): JsonObject;
}
