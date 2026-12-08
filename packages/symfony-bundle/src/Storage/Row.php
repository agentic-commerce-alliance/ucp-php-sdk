<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Storage;

/**
 * Reads typed values out of a database row. Drivers return integers as strings or as integers
 * depending on platform and configuration, so a value is narrowed here rather than cast blindly.
 *
 * @internal
 */
final class Row
{
    /**
     * @param array<string, mixed> $row
     */
    public static function string(array $row, string $column): string
    {
        return self::toString($row[$column] ?? null, $column);
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function int(array $row, string $column): int
    {
        return self::toInt($row[$column] ?? null, $column);
    }

    public static function toString(mixed $value, string $what = 'value'): string
    {
        if (is_string($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value) || $value instanceof \Stringable) {
            return (string) $value;
        }

        throw new \UnexpectedValueException(sprintf('Expected a string-like %s from storage, got %s.', $what, get_debug_type($value)));
    }

    public static function toInt(mixed $value, string $what = 'value'): int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && is_numeric($value)) {
            return (int) $value;
        }
        if (is_float($value)) {
            return (int) $value;
        }

        throw new \UnexpectedValueException(sprintf('Expected an integer-like %s from storage, got %s.', $what, get_debug_type($value)));
    }
}
