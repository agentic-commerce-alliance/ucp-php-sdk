<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Order;

/**
 * One entry of the append-only shipment log (`fulfillment_event.json`).
 */
final readonly class OrderFulfillmentEvent
{
    /**
     * @param list<OrderLineQuantity> $lineItems
     * @param string                  $occurredAt RFC 3339 date-time
     */
    public function __construct(
        public string $id,
        public string $occurredAt,
        public string $type,
        public array $lineItems,
        public ?string $trackingNumber = null,
        public ?string $trackingUrl = null,
        public ?string $carrier = null,
    ) {
    }
}
