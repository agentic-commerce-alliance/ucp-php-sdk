<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Capability;

/**
 * `day` of a `common/types/daily_hour.json` entry.
 */
enum DayOfWeek: string
{
    case Monday = 'monday';
    case Tuesday = 'tuesday';
    case Wednesday = 'wednesday';
    case Thursday = 'thursday';
    case Friday = 'friday';
    case Saturday = 'saturday';
    case Sunday = 'sunday';
}
