<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Capability;

/**
 * A weekly opening interval (`common/types/daily_hour.json`). `$opens` and `$closes` are local
 * `HH:MM` times in the containing location's timezone; a day may carry several intervals.
 */
final class DailyHour
{
    private const TIME_PATTERN = '/^([01][0-9]|2[0-3]):[0-5][0-9]$/';

    public function __construct(
        public readonly DayOfWeek $day,
        public readonly string $opens,
        public readonly string $closes,
    ) {
        if (preg_match(self::TIME_PATTERN, $opens) !== 1 || preg_match(self::TIME_PATTERN, $closes) !== 1) {
            throw new \InvalidArgumentException('Opening hours need opens and closes as HH:MM.');
        }
    }
}
