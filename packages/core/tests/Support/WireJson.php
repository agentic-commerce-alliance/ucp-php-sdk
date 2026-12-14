<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Support;

/**
 * Reads values out of a decoded JSON response so tests can assert on the wire shape without
 * PHPStan having to follow `mixed` through every nested offset.
 */
final class WireJson
{
    /**
     * @return array<array-key, mixed>
     */
    public static function object(string $json): array
    {
        $decoded = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);

        if (! is_array($decoded)) {
            throw new \UnexpectedValueException('The response body is not a JSON object.');
        }

        return $decoded;
    }

    /**
     * The value at a path of keys, or null when any step is missing.
     *
     * @param array<array-key, mixed> $data
     */
    public static function at(array $data, string|int ...$path): mixed
    {
        $value = $data;

        foreach ($path as $key) {
            if (! is_array($value) || ! array_key_exists($key, $value)) {
                return null;
            }

            $value = $value[$key];
        }

        return $value;
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function has(array $data, string|int ...$path): bool
    {
        $value = $data;

        foreach ($path as $key) {
            if (! is_array($value) || ! array_key_exists($key, $value)) {
                return false;
            }

            $value = $value[$key];
        }

        return true;
    }
}
