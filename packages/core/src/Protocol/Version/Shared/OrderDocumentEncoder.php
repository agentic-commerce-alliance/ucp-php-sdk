<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol\Version\Shared;

use Ucp\Sdk\Domain\Common\Item;
use Ucp\Sdk\Domain\Common\Total;
use Ucp\Sdk\Domain\Order\Order;
use Ucp\Sdk\Domain\Order\OrderAdjustment;
use Ucp\Sdk\Domain\Order\OrderExpectation;
use Ucp\Sdk\Domain\Order\OrderFulfillmentEvent;
use Ucp\Sdk\Domain\Order\OrderLineItem;
use Ucp\Sdk\Domain\Order\OrderLineQuantity;

/**
 * Turns an `Order` into the members of `shopping/order.json`, without the `ucp` envelope.
 *
 * The two spec versions share the order shape; they differ in what 2026-08-25 added (`policies`,
 * `item.quantity_unit`), so the version codecs pick the flavour and nothing else. Units and unit
 * prices go through the version's common codec, as they do on a cart.
 */
final class OrderDocumentEncoder
{
    public function __construct(private readonly bool $withPolicies, private readonly AbstractCommonCodec $common)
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
            $document['messages'] = array_map($this->common->encodeMessage(...), $order->messages);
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
        $item = $this->item($line->item);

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
     * `item.json` requires `title` and `price` on an order, which the common `Item` leaves optional
     * for the requests that only name an id.
     *
     * @return array<string, mixed>
     */
    private function item(Item $item): array
    {
        if ($item->title === null || $item->price === null) {
            throw new \LogicException(sprintf('Order item "%s" needs a title and a price.', $item->id));
        }

        $wire = ['id' => $item->id, 'title' => $item->title, 'price' => $item->price];

        if ($item->listPrice !== null) {
            $wire['list_price'] = $item->listPrice;
        }

        if ($item->imageUrl !== null) {
            $wire['image_url'] = $item->imageUrl;
        }

        if ($item->quantityUnit !== null && $this->common->carriesStructuredUnits()) {
            $wire['quantity_unit'] = $this->common->encodeQuantityUnit($item->quantityUnit);
        }

        if ($item->unitPrice !== null) {
            $wire['unit_price'] = $this->common->encodeUnitPrice($item->unitPrice);
        }

        return $wire;
    }

    /**
     * Keeps the order document's own member order (`amount` before `display_text`), so it cannot
     * reuse the common codec's total encoder.
     *
     * @return array<string, mixed>
     */
    private function total(Total $total): array
    {
        $wire = ['type' => $total->type, 'amount' => $total->amount];

        if ($total->displayText !== null) {
            $wire['display_text'] = $total->displayText;
        }

        if ($total->lines !== []) {
            $wire['lines'] = array_map(static fn ($line): array => ['display_text' => $line->displayText, 'amount' => $line->amount], $total->lines);
        }

        return $wire;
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
            'destination' => AddressWire::encode($expectation->destination),
        ];

        foreach (['description' => $expectation->description, 'fulfillable_on' => $expectation->fulfillableOn] as $key => $value) {
            if ($value !== null) {
                $wire[$key] = $value;
            }
        }

        return $wire;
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

        foreach (['tracking_number' => $event->trackingNumber, 'tracking_url' => $event->trackingUrl, 'carrier' => $event->carrier, 'description' => $event->description] as $key => $value) {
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
            $wire['line_items'] = array_map($this->adjustedLine(...), $adjustment->lineItems);
        }

        if ($adjustment->totals !== []) {
            $wire['totals'] = array_map($this->total(...), $adjustment->totals);
        }

        if ($adjustment->description !== null) {
            $wire['description'] = $adjustment->description;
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

    /**
     * An adjustment's line reference, with the settled `measure` where the version defines one.
     *
     * @return array<string, mixed>
     */
    private function adjustedLine(OrderLineQuantity $reference): array
    {
        $wire = $this->reference($reference);

        if ($reference->measure !== null && $this->common->carriesStructuredUnits()) {
            $wire['measure'] = $this->common->encodeMeasure($reference->measure);
        }

        return $wire;
    }
}
