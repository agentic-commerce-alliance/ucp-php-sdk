<?php

declare(strict_types=1);

namespace Ucp\Sdk\Provider;

use Ucp\Sdk\Domain\Common\JsonObject;
use Ucp\Sdk\Kernel\PaymentHandlerSourceInterface;
use Ucp\Sdk\Kernel\RequestContext;

/**
 * Publishes the descriptors of the configured payment handlers as `ucp.payment_handlers`, keyed by
 * handler name. Each handler is asked per request, so it can filter on the checkout it answers for.
 * A set a stage put on the request context (`RequestContext::ATTR_PAYMENT_HANDLERS`) wins, and the
 * catalog is then not asked.
 */
final class PaymentHandlerCatalog implements PaymentHandlerSourceInterface
{
    /**
     * @param iterable<PaymentHandlerInterface> $handlers
     */
    public function __construct(private readonly iterable $handlers)
    {
    }

    public function handlersFor(RequestContext $context): JsonObject
    {
        $byName = [];
        foreach ($this->handlers as $handler) {
            $descriptor = $handler->descriptor($context);
            if ($descriptor !== null) {
                $byName[$descriptor->name][] = $descriptor->toWire();
            }
        }

        return new JsonObject($byName);
    }
}
