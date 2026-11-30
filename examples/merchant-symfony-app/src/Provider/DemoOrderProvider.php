<?php

declare(strict_types=1);

namespace Ucp\Example\Merchant\Provider;

use Ucp\Example\Merchant\State\MerchantStateStore;
use Ucp\Sdk\Domain\Common\JsonObject;
use Ucp\Sdk\Domain\Order\Order;
use Ucp\Sdk\Domain\Order\OrderExpectation;
use Ucp\Sdk\Domain\Order\OrderFulfillmentEvent;
use Ucp\Sdk\Domain\Order\OrderItem;
use Ucp\Sdk\Domain\Order\OrderLineItem;
use Ucp\Sdk\Domain\Order\OrderLineQuantity;
use Ucp\Sdk\Domain\Order\OrderQuantity;
use Ucp\Sdk\Domain\Order\OrderTotal;
use Ucp\Sdk\Domain\Profile\PlatformProfile;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Provider\OrderProviderInterface;

final readonly class DemoOrderProvider implements OrderProviderInterface
{
    public function __construct(
        private MerchantStateStore $store,
    ) {
    }

    public function find(string $id, RequestContext $context): ?Order
    {
        $record = $this->store->read(static fn (array $state): ?array => $state['orders'][$id] ?? null);

        if ($record === null) {
            return null;
        }

        $owner = is_string($record['platform_id'] ?? null) ? $record['platform_id'] : null;
        $platformProfile = $context->attribute(RequestContext::ATTR_PLATFORM_PROFILE);
        $caller = $platformProfile instanceof PlatformProfile ? $platformProfile->uri : null;

        if ($owner !== null && $caller !== null && $owner !== $caller) {
            return null;
        }

        return $this->hydrate($record);
    }

    /**
     * Advances fulfillment on an order (used by the simulation controller to trigger live webhooks).
     */
    public function advanceFulfillment(string $orderId, string $eventType = 'shipped'): ?Order
    {
        $updated = $this->store->transaction(static function (array &$state) use ($orderId, $eventType): ?array {
            $record = $state['orders'][$orderId] ?? null;

            if (! is_array($record)) {
                return null;
            }

            $eventLines = [];
            $updatedLines = [];

            foreach (is_array($record['line_items'] ?? null) ? $record['line_items'] : [] as $line) {
                if (! is_array($line)) {
                    continue;
                }

                $total = is_int($line['total'] ?? null) ? $line['total'] : 1;
                $fulfilled = is_int($line['fulfilled'] ?? null) ? $line['fulfilled'] : 0;
                $nextFulfilled = $eventType === 'delivered' ? $total : min($total, max($fulfilled, 1));
                $line['fulfilled'] = $nextFulfilled;
                $updatedLines[] = $line;
                $eventLines[] = [
                    'id' => is_string($line['id'] ?? null) ? $line['id'] : 'line_1',
                    'quantity' => max(1, $nextFulfilled),
                ];
            }

            $record['line_items'] = $updatedLines;
            $events = is_array($record['events'] ?? null) ? $record['events'] : [];
            $events[] = [
                'id' => 'evt_' . bin2hex(random_bytes(5)),
                'occurred_at' => (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM),
                'type' => $eventType,
                'line_items' => $eventLines,
                'tracking_number' => 'TRK-' . strtoupper(substr(hash('sha256', $orderId), 0, 10)),
                'carrier' => 'AlpineExpress',
            ];
            $record['events'] = $events;
            $state['orders'][$orderId] = $record;

            return $record;
        });

        return $updated !== null ? $this->hydrate($updated) : null;
    }

    /**
     * @param array<string, mixed> $record
     */
    private function hydrate(array $record): Order
    {
        $lineItems = [];
        $expectationLines = [];

        foreach (is_array($record['line_items'] ?? null) ? $record['line_items'] : [] as $raw) {
            if (! is_array($raw)) {
                continue;
            }

            $lineId = is_string($raw['id'] ?? null) ? $raw['id'] : 'line_1';
            $totalQty = is_int($raw['total'] ?? null) ? $raw['total'] : 1;
            $originalQty = is_int($raw['original'] ?? null) ? $raw['original'] : $totalQty;
            $fulfilledQty = is_int($raw['fulfilled'] ?? null) ? $raw['fulfilled'] : 0;
            $lineSubtotal = is_int($raw['subtotal'] ?? null) ? $raw['subtotal'] : 0;

            $lineItems[] = new OrderLineItem(
                $lineId,
                new OrderItem(
                    is_string($raw['item_id'] ?? null) ? $raw['item_id'] : 'sku',
                    is_string($raw['title'] ?? null) ? $raw['title'] : 'Item',
                    is_int($raw['price'] ?? null) ? $raw['price'] : 0,
                    is_string($raw['image_url'] ?? null) ? $raw['image_url'] : null,
                ),
                new OrderQuantity($originalQty, $totalQty, $fulfilledQty),
                [
                    new OrderTotal('subtotal', $lineSubtotal),
                    new OrderTotal('total', $lineSubtotal),
                ],
            );

            $expectationLines[] = new OrderLineQuantity($lineId, max(1, $totalQty));
        }

        $subtotal = is_int($record['subtotal'] ?? null) ? $record['subtotal'] : 0;
        $discount = is_int($record['discount'] ?? null) ? $record['discount'] : 0;
        $shipping = is_int($record['shipping'] ?? null) ? $record['shipping'] : 0;
        $tax = is_int($record['tax'] ?? null) ? $record['tax'] : 0;
        $total = is_int($record['total'] ?? null) ? $record['total'] : 0;

        $totals = [new OrderTotal('subtotal', $subtotal)];

        if ($discount > 0) {
            $totals[] = new OrderTotal('discount', -$discount);
        }

        $totals[] = new OrderTotal('fulfillment', $shipping);
        $totals[] = new OrderTotal('tax', $tax);
        $totals[] = new OrderTotal('total', $total);

        $events = [];

        foreach (is_array($record['events'] ?? null) ? $record['events'] : [] as $rawEvent) {
            if (! is_array($rawEvent) || ! is_string($rawEvent['id'] ?? null) || ! is_string($rawEvent['occurred_at'] ?? null) || ! is_string($rawEvent['type'] ?? null)) {
                continue;
            }

            $evLines = [];

            foreach (is_array($rawEvent['line_items'] ?? null) ? $rawEvent['line_items'] : [] as $evLine) {
                if (is_array($evLine) && is_string($evLine['id'] ?? null) && is_int($evLine['quantity'] ?? null)) {
                    $evLines[] = new OrderLineQuantity($evLine['id'], max(1, $evLine['quantity']));
                }
            }

            $events[] = new OrderFulfillmentEvent(
                $rawEvent['id'],
                $rawEvent['occurred_at'],
                $rawEvent['type'],
                $evLines,
                is_string($rawEvent['tracking_number'] ?? null) ? $rawEvent['tracking_number'] : null,
                null,
                is_string($rawEvent['carrier'] ?? null) ? $rawEvent['carrier'] : null,
            );
        }

        $expectations = $expectationLines !== []
            ? [
                new OrderExpectation(
                    'exp_1',
                    $expectationLines,
                    'shipping',
                    new JsonObject(['address_country' => 'US', 'address_locality' => 'Denver']),
                ),
            ]
            : [];

        return new Order(
            is_string($record['id'] ?? null) ? $record['id'] : 'ord',
            is_string($record['checkout_id'] ?? null) ? $record['checkout_id'] : 'chk',
            is_string($record['permalink_url'] ?? null) ? $record['permalink_url'] : 'https://localhost/orders/ord',
            is_string($record['currency'] ?? null) ? $record['currency'] : 'USD',
            $lineItems,
            $totals,
            $expectations,
            $events,
        );
    }
}
