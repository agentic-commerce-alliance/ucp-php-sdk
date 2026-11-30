<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol\Version\V20260408;

use Ucp\Sdk\Domain\Order\Order;
use Ucp\Sdk\Internal\Wire\OrderDocumentEncoder;
use Ucp\Sdk\Kernel\Operation\OperationDefinition;
use Ucp\Sdk\Module\OrderModule;
use Ucp\Sdk\Protocol\WireEncoderInterface;

/**
 * Encodes an `Order` as the UCP 2026-04-08 `shopping/order.json` document.
 */
final readonly class OrderCodec implements WireEncoderInterface
{
    private OrderDocumentEncoder $document;

    public function __construct()
    {
        $this->document = new OrderDocumentEncoder(false, false);
    }

    public function supports(OperationDefinition $operation): bool
    {
        return $operation->name === OrderModule::GET_ORDER;
    }

    public function encode(OperationDefinition $operation, object $result): array
    {
        if (! $result instanceof Order) {
            throw new \InvalidArgumentException(sprintf('Operation "%s" encodes an %s, %s given.', $operation->name, Order::class, $result::class));
        }

        return $this->document->encode($result);
    }
}
