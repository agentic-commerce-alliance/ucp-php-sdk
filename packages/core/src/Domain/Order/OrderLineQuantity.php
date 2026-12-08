<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Order;

use Ucp\Sdk\Domain\Common\Measure;

/**
 * A quantity of one order line, as an expectation, shipment or adjustment refers to it.
 *
 * Adjustments carry signed quantities (a return is negative); expectations and shipments are at
 * least 1, which the wire schema enforces.
 */
final class OrderLineQuantity
{
    /**
     * @param ?Measure $measure on an adjustment only: the settled measurement it reconciles, such as
     *                         the actual picked weight. The specification requires it when a line's
     *                         price settles against a measurement, in the unit of the line's
     *                         `unit_price` measure, with `quantity` 0 for a pure price settlement
     *                         (`shopping/order`, "Example: count-sold, measure-priced settlement").
     *                         2026-08-25 only: 2026-04-08 has no such field, so it is not sent there.
     */
    public function __construct(
        public readonly string $lineItemId,
        public readonly int $quantity,
        public readonly ?Measure $measure = null,
    ) {
        if (trim($lineItemId) === '') {
            throw new \InvalidArgumentException('An order line reference needs a line item id.');
        }
    }
}
