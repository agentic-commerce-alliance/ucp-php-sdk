<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Support;

use Ucp\Sdk\Domain\Common\JsonObject;
use Ucp\Sdk\Domain\Order\Order;
use Ucp\Sdk\Domain\Order\OrderAdjustment;
use Ucp\Sdk\Domain\Order\OrderExpectation;
use Ucp\Sdk\Domain\Order\OrderFulfillmentEvent;
use Ucp\Sdk\Domain\Order\OrderItem;
use Ucp\Sdk\Domain\Order\OrderLineItem;
use Ucp\Sdk\Domain\Order\OrderLineQuantity;
use Ucp\Sdk\Domain\Order\OrderQuantity;
use Ucp\Sdk\Domain\Order\OrderTotal;
use Ucp\Sdk\Enum\OrderAdjustmentStatus;

/**
 * A fully populated order: one shipped-in-part line, one untouched line, a delivery promise, one
 * shipment and one refund. Every optional member is set, so a codec that drops one shows up.
 */
final class OrderFixtures
{
    public static function order(string $id = 'order_abc123'): Order
    {
        $destination = new JsonObject(['street_address' => '1 Main St', 'address_locality' => 'Springfield', 'address_country' => 'US', 'postal_code' => '12345']);

        return new Order(
            $id,
            'chk_123',
            'https://shop.example/orders/' . $id,
            'USD',
            [
                new OrderLineItem(
                    'li_1',
                    new OrderItem('sku_shirt', 'Blue Shirt', 2500, 'https://shop.example/shirt.png', new JsonObject(['unit' => 'C62', 'scale' => 0, 'display_text' => 'each'])),
                    new OrderQuantity(3, 3, 1),
                    [new OrderTotal('subtotal', 7500), new OrderTotal('total', 7500)],
                ),
                new OrderLineItem(
                    'li_2',
                    new OrderItem('sku_hat', 'Red Hat', 1500),
                    new OrderQuantity(null, 1, 0),
                    [new OrderTotal('subtotal', 1500), new OrderTotal('total', 1500)],
                    'li_1',
                ),
            ],
            [new OrderTotal('subtotal', 9000), new OrderTotal('discount', -500, 'Spring sale'), new OrderTotal('total', 8500)],
            [new OrderExpectation('exp_1', [new OrderLineQuantity('li_1', 3)], 'shipping', $destination, '2026-02-01T00:00:00Z')],
            [new OrderFulfillmentEvent('evt_1', '2026-01-20T10:00:00Z', 'shipped', [new OrderLineQuantity('li_1', 1)], '1Z999', 'https://carrier.example/1Z999', 'UPS')],
            [new OrderAdjustment('adj_1', 'refund', '2026-01-25T10:00:00Z', OrderAdjustmentStatus::Completed, [new OrderLineQuantity('li_2', -1)], [new OrderTotal('total', -1500)])],
            'Order #1001',
            [new JsonObject(['type' => 'dev.ucp.shopping.policy.return', 'description' => ['plain' => '30 day returns'], 'url' => 'https://shop.example/returns'])],
            [new JsonObject(['type' => 'info', 'code' => 'shipped_in_parts', 'content' => 'Shipping in two parts.'])],
        );
    }
}
