<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Order;

use Ucp\Sdk\Enum\OrderLineStatus;

/**
 * How much of an order line was ordered and how much has shipped (`order_line_item.json#quantity`).
 *
 * All three are integer step counts of the line's `quantity_unit`, or whole items when it has none.
 */
final class OrderQuantity
{
    private const MAX = 9007199254740991;

    /**
     * @param int|null $original quantity from the originating checkout, when the business keeps it
     * @param int      $total    current active quantity; differs from `$original` after edits or returns
     * @param int      $fulfilled quantity shipped or handed over so far
     */
    public function __construct(
        public readonly ?int $original,
        public readonly int $total,
        public readonly int $fulfilled,
    ) {
        foreach (['original' => $original, 'total' => $total, 'fulfilled' => $fulfilled] as $name => $value) {
            if ($value !== null && ($value < 0 || $value > self::MAX)) {
                throw new \InvalidArgumentException(sprintf('Order quantity "%s" must be between 0 and %d.', $name, self::MAX));
            }
        }
    }

    /**
     * The line status derived from the quantities, never stored: `removed` when nothing is left,
     * `fulfilled` when everything active has shipped, `partial` when some has, else `processing`.
     */
    public function status(): OrderLineStatus
    {
        return match (true) {
            $this->total === 0 => OrderLineStatus::Removed,
            $this->fulfilled >= $this->total => OrderLineStatus::Fulfilled,
            $this->fulfilled > 0 => OrderLineStatus::Partial,
            default => OrderLineStatus::Processing,
        };
    }
}
