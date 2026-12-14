<?php

declare(strict_types=1);

namespace Ucp\Sdk\Module;

use Ucp\Sdk\Domain\Order\Order;
use Ucp\Sdk\Enum\UcpCapability;
use Ucp\Sdk\Error\ResourceNotFoundException;
use Ucp\Sdk\Kernel\Operation\CapabilityModuleInterface;
use Ucp\Sdk\Kernel\Operation\OperationCall;
use Ucp\Sdk\Kernel\Operation\OperationDefinition;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Provider\OrderProviderInterface;

/**
 * `dev.ucp.shopping.order`: read one order's current state.
 *
 * A missing order is a business outcome (`not_found`, HTTP 200), which the operation bus renders
 * from the exception thrown here.
 */
final class OrderModule implements CapabilityModuleInterface
{
    public const GET_ORDER = 'get_order';

    public function __construct(private readonly OrderProviderInterface $orders)
    {
    }

    public static function getOrderDefinition(): OperationDefinition
    {
        return new OperationDefinition(
            self::GET_ORDER,
            UcpCapability::Order->value,
            'GET',
            '/orders/{id}',
            false,
            null,
            'shopping/order.json',
            null,
            [],
            'Get the current state of an order as a full snapshot.',
            [],
            false,
        );
    }

    public function capabilities(): array
    {
        return [UcpCapability::Order->value];
    }

    public function operations(): array
    {
        return [self::getOrderDefinition()];
    }

    public function execute(OperationCall $call, object|array $command, RequestContext $context): Order
    {
        $id = $call->resourceId ?? '';
        $order = $id === '' ? null : $this->orders->find($id, $context);

        return $order ?? throw ResourceNotFoundException::forResource('order', $id);
    }
}
