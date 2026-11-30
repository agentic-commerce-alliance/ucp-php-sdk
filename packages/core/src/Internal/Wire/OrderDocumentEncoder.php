<?php

declare(strict_types=1);

namespace Ucp\Sdk\Internal\Wire;

use Ucp\Sdk\Domain\Order\Order;
use Ucp\Sdk\Domain\Order\OrderAdjustment;
use Ucp\Sdk\Domain\Order\OrderExpectation;
use Ucp\Sdk\Domain\Order\OrderFulfillmentEvent;
use Ucp\Sdk\Domain\Order\OrderLineItem;
use Ucp\Sdk\Domain\Order\OrderLineQuantity;
use Ucp\Sdk\Domain\Order\OrderTotal;

/**
 * Turns an `Order` into the members of `shopping/order.json`, without the `ucp` envelope.
 *
 * The two spec versions share the order shape; they differ in what 2026-08-25 added (`policies`,
 * `item.quantity_unit`), so the version codecs pick the flavour and nothing else.
 */
final readonly class OrderDocumentEncoder
{
    public function __construct(private bool $withPolicies, private bool $withQuantityUnit)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function encode(Order $order): array
    {
        $document = [
            'id' => $order->id,
            'checkout_id' => $order->checkoutId,
            'permalink_url' => $order->permalinkUrl,
            'line_items' => array_map($this->line(...), $order->lineItems),
            'fulfillment' => [
                'expectations' => array_map($this->expectation(...), $order->expectations),
                'events' => array_map($this->event(...), $order->events),
            ],
            'currency' => $order->currency,
            'totals' => array_map($this->total(...), $order->totals),
        ];

        if ($order->label !== null) {
            $document['label'] = $order->label;
        }

        if ($order->adjustments !== []) {
            $document['adjustments'] = array_map($this->adjustment(...), $order->adjustments);
        }

        if ($this->withPolicies && $order->policies !== []) {
            $document['policies'] = $order->policies;
        }

        if ($order->messages !== []) {
            $document['messages'] = $order->messages;
        }

        if ($order->attribution !== null) {
            $document['attribution'] = $order->attribution;
        }

        return $document;
    }

    /**
     * @return array<string, mixed>
     */
    private function line(OrderLineItem $line): array
    {
        $item = ['id' => $line->item->id, 'title' => $line->item->title, 'price' => $line->item->price];

        if ($line->item->imageUrl !== null) {
            $item['image_url'] = $line->item->imageUrl;
        }

        if ($this->withQuantityUnit && $line->item->quantityUnit !== null) {
            $item['quantity_unit'] = $line->item->quantityUnit;
        }

        $quantity = ['total' => $line->quantity->total, 'fulfilled' => $line->quantity->fulfilled];

        if ($line->quantity->original !== null) {
            $quantity = ['original' => $line->quantity->original] + $quantity;
        }

        $wire = [
            'id' => $line->id,
            'item' => $item,
            'quantity' => $quantity,
            'totals' => array_map($this->total(...), $line->totals),
            'status' => $line->status()->value,
        ];

        return $line->parentId === null ? $wire : $wire + ['parent_id' => $line->parentId];
    }

    /**
     * @return array<string, mixed>
     */
    private function total(OrderTotal $total): array
    {
        $wire = ['type' => $total->type, 'amount' => $total->amount];

        return $total->displayText === null ? $wire : $wire + ['display_text' => $total->displayText];
    }

    /**
     * @return array<string, mixed>
     */
    private function expectation(OrderExpectation $expectation): array
    {
        $wire = [
            'id' => $expectation->id,
            'line_items' => array_map($this->reference(...), $expectation->lineItems),
            'method_type' => $expectation->methodType,
            'destination' => $expectation->destination,
        ];

        return $expectation->fulfillableOn === null ? $wire : $wire + ['fulfillable_on' => $expectation->fulfillableOn];
    }

    /**
     * @return array<string, mixed>
     */
    private function event(OrderFulfillmentEvent $event): array
    {
        $wire = [
            'id' => $event->id,
            'occurred_at' => $event->occurredAt,
            'type' => $event->type,
            'line_items' => array_map($this->reference(...), $event->lineItems),
        ];

        foreach (['tracking_number' => $event->trackingNumber, 'tracking_url' => $event->trackingUrl, 'carrier' => $event->carrier] as $key => $value) {
            if ($value !== null) {
                $wire[$key] = $value;
            }
        }

        return $wire;
    }

    /**
     * @return array<string, mixed>
     */
    private function adjustment(OrderAdjustment $adjustment): array
    {
        $wire = [
            'id' => $adjustment->id,
            'type' => $adjustment->type,
            'occurred_at' => $adjustment->occurredAt,
            'status' => $adjustment->status->value,
        ];

        if ($adjustment->lineItems !== []) {
            $wire['line_items'] = array_map($this->reference(...), $adjustment->lineItems);
        }

        if ($adjustment->totals !== []) {
            $wire['totals'] = array_map($this->total(...), $adjustment->totals);
        }

        return $wire;
    }

    /**
     * @return array{id: string, quantity: int}
     */
    private function reference(OrderLineQuantity $reference): array
    {
        return ['id' => $reference->lineItemId, 'quantity' => $reference->quantity];
    }
}
