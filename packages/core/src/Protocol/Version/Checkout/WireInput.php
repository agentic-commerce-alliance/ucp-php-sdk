<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol\Version\Checkout;

use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;

/**
 * Typed access to a decoded request payload; every violation becomes an `invalid_request` that
 * names the member by JSON pointer.
 */
final class WireInput
{
    public static function fail(string $path, string $message): UcpProtocolException
    {
        return new UcpProtocolException(
            ProtocolErrorCode::InvalidRequest,
            $message,
            null,
            null,
            [['path' => $path, 'content' => $message]],
        );
    }

    /**
     * @return array<string, mixed>
     */
    public static function object(mixed $value, string $path): array
    {
        if (! is_array($value) || ($value !== [] && array_is_list($value))) {
            throw self::fail($path, 'Expected a JSON object.');
        }

        $object = [];
        foreach ($value as $key => $member) {
            $object[(string) $key] = $member;
        }

        return $object;
    }

    /**
     * @return list<mixed>
     */
    public static function list(mixed $value, string $path): array
    {
        if (! is_array($value) || ! array_is_list($value)) {
            throw self::fail($path, 'Expected a JSON array.');
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $object
     *
     * @return array<string, mixed>|null
     */
    public static function optObject(array $object, string $key, string $path): ?array
    {
        return array_key_exists($key, $object) ? self::object($object[$key], $path . '/' . $key) : null;
    }

    /**
     * @param array<string, mixed> $object
     */
    public static function string(array $object, string $key, string $path): string
    {
        $value = $object[$key] ?? null;
        if (! is_string($value) || $value === '') {
            throw self::fail($path . '/' . $key, sprintf('"%s" must be a non-empty string.', $key));
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $object
     */
    public static function optString(array $object, string $key, string $path): ?string
    {
        if (! array_key_exists($key, $object)) {
            return null;
        }

        if (! is_string($object[$key])) {
            throw self::fail($path . '/' . $key, sprintf('"%s" must be a string.', $key));
        }

        return $object[$key];
    }

    /**
     * @param array<string, mixed> $object
     */
    public static function int(array $object, string $key, string $path): int
    {
        $value = $object[$key] ?? null;
        if (! is_int($value)) {
            throw self::fail($path . '/' . $key, sprintf('"%s" must be an integer.', $key));
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $object
     */
    public static function optInt(array $object, string $key, string $path): ?int
    {
        return array_key_exists($key, $object) ? self::int($object, $key, $path) : null;
    }

    /**
     * @param array<string, mixed> $object
     */
    public static function bool(array $object, string $key, string $path): bool
    {
        $value = $object[$key] ?? null;
        if (! is_bool($value)) {
            throw self::fail($path . '/' . $key, sprintf('"%s" must be a boolean.', $key));
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $object
     */
    public static function optBool(array $object, string $key, string $path): ?bool
    {
        return array_key_exists($key, $object) ? self::bool($object, $key, $path) : null;
    }
}
