<?php

declare(strict_types=1);

namespace Ucp\Sdk\Provider;

use Ucp\Sdk\Domain\Common\JsonObject;
use Ucp\Sdk\Kernel\PaymentHandlerSourceInterface;
use Ucp\Sdk\Kernel\RequestContext;

/**
 * Publishes the descriptors of the configured payment handlers as `ucp.payment_handlers`, keyed by
 * handler name. When negotiation already narrowed the set (`RequestContext::ATTR_PAYMENT_HANDLERS`)
 * the envelope assembler uses that and never asks the catalog.
 */
final readonly class PaymentHandlerCatalog implements PaymentHandlerSourceInterface
{
    /**
     * @param iterable<PaymentHandlerInterface> $handlers
     */
    public function __construct(private iterable $handlers)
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
