<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Order;

/**
 * A quantity of one order line, as an expectation, shipment or adjustment refers to it.
 *
 * Adjustments carry signed quantities (a return is negative); expectations and shipments are at
 * least 1, which the wire schema enforces.
 */
final readonly class OrderLineQuantity
{
    public function __construct(
        public string $lineItemId,
        public int $quantity,
    ) {
        if (trim($lineItemId) === '') {
            throw new \InvalidArgumentException('An order line reference needs a line item id.');
        }
    }
}
