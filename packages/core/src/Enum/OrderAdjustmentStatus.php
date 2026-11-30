<?php

declare(strict_types=1);

namespace Ucp\Sdk\Enum;

/**
 * The state of a post-order adjustment (`adjustment.json`).
 */
enum OrderAdjustmentStatus: string
{
    case Pending = 'pending';
    case Completed = 'completed';
    case Failed = 'failed';
}
