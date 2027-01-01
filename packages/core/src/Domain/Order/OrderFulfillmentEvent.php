<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Order;

/**
 * One entry of the append-only shipment log (`fulfillment_event.json`).
 */
final class OrderFulfillmentEvent
{
    /**
     * @param list<OrderLineQuantity> $lineItems
     * @param string                  $occurredAt RFC 3339 date-time
     * @param ?string                 $description human-readable shipment status, such as "Out for delivery"
     */
    public function __construct(
        public readonly string $id,
        public readonly string $occurredAt,
        public readonly string $type,
        public readonly array $lineItems,
        public readonly ?string $trackingNumber = null,
        public readonly ?string $trackingUrl = null,
        public readonly ?string $carrier = null,
        public readonly ?string $description = null,
    ) {
    }
}
