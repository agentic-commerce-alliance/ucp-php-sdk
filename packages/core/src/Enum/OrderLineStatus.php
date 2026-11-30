<?php

declare(strict_types=1);

namespace Ucp\Sdk\Enum;

/**
 * The derived status of an order line item (`order_line_item.json`).
 *
 * `removed` when the total quantity is 0, `fulfilled` when everything ordered is fulfilled,
 * `partial` when some of it is, `processing` otherwise.
 */
enum OrderLineStatus: string
{
    case Processing = 'processing';
    case Partial = 'partial';
    case Fulfilled = 'fulfilled';
    case Removed = 'removed';
}
