<?php

declare(strict_types=1);

namespace Ucp\Sdk\Kernel;

use Ucp\Sdk\Domain\Common\JsonObject;

/**
 * Where the response envelope gets `ucp.payment_handlers`: the handlers resolved for this request
 * (`payment_handler.json#/$defs/response_schema`), unless a stage already put a set on the request
 * context as `RequestContext::ATTR_PAYMENT_HANDLERS`.
 */
interface PaymentHandlerSourceInterface
{
    public function handlersFor(RequestContext $context): JsonObject;
}
