<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Order;

use Ucp\Sdk\Domain\Common\Total;
use Ucp\Sdk\Enum\OrderAdjustmentStatus;

/**
 * A post-order event that exists apart from fulfillment: refund, return, credit, cancellation.
 */
final readonly class OrderAdjustment
{
    /**
     * @param string                  $occurredAt RFC 3339 date-time
     * @param list<OrderLineQuantity> $lineItems  signed quantities
     * @param list<Total>        $totals
     */
    public function __construct(
        public string $id,
        public string $type,
        public string $occurredAt,
        public OrderAdjustmentStatus $status,
        public array $lineItems = [],
        public array $totals = [],
    ) {
    }
}
