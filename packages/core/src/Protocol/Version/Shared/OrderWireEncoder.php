<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol\Version\Shared;

use Ucp\Sdk\Domain\Order\Order;
use Ucp\Sdk\Kernel\Operation\OperationDefinition;
use Ucp\Sdk\Module\OrderModule;
use Ucp\Sdk\Protocol\WireEncoderInterface;

/**
 * What every version's order codec shares: it serves `get_order` and encodes an `Order` and nothing else.
 * A version supplies only the document encoder configured for its schema.
 */
abstract class OrderWireEncoder implements WireEncoderInterface
{
    public function __construct(private readonly OrderDocumentEncoder $document)
    {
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
