<?php

declare(strict_types=1);

namespace Ucp\Sdk\Repository\Record;

enum IdempotencyStatus: string
{
    /** A request owns the key and has not finished; concurrent duplicates must not run. */
    case InFlight = 'in_flight';
    case Completed = 'completed';
}
