<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Order;

use Ucp\Sdk\Domain\Common\Total;
use Ucp\Sdk\Enum\OrderAdjustmentStatus;

/**
 * A post-order event that exists apart from fulfillment: refund, return, credit, cancellation.
 */
final class OrderAdjustment
{
    /**
     * @param string                  $occurredAt RFC 3339 date-time
     * @param list<OrderLineQuantity> $lineItems  signed quantities
     * @param list<Total>        $totals
     * @param ?string                 $description human-readable reason, such as "Defective item"
     */
    public function __construct(
        public readonly string $id,
        public readonly string $type,
        public readonly string $occurredAt,
        public readonly OrderAdjustmentStatus $status,
        public readonly array $lineItems = [],
        public readonly array $totals = [],
        public readonly ?string $description = null,
    ) {
    }
}
