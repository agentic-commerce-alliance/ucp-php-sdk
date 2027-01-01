<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Capability;

/**
 * A date-specific operating interval or full closure (`common/types/exception_hour.json`). The
 * dates are inclusive local `YYYY-MM-DD` dates in the containing location's timezone. Without
 * `$opens` and `$closes` the location is closed on those dates.
 */
final class ExceptionHour
{
    private const TIME_PATTERN = '/^([01][0-9]|2[0-3]):[0-5][0-9]$/';

    public function __construct(
        public readonly string $validFrom,
        public readonly string $validThrough,
        public readonly ?string $opens = null,
        public readonly ?string $closes = null,
        public readonly ?string $title = null,
    ) {
        if (! self::isDate($validFrom) || ! self::isDate($validThrough)) {
            throw new \InvalidArgumentException('Exception hours need valid_from and valid_through as YYYY-MM-DD.');
        }

        if (($opens === null) !== ($closes === null)) {
            throw new \InvalidArgumentException('Exception hours need both opens and closes, or neither.');
        }

        foreach ([$opens, $closes] as $time) {
            if ($time !== null && preg_match(self::TIME_PATTERN, $time) !== 1) {
                throw new \InvalidArgumentException('Exception hours need opens and closes as HH:MM.');
            }
        }
    }

    private static function isDate(string $value): bool
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value;
    }
}
