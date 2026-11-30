<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol\Version\Shared;

use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;

/**
 * Reads typed values out of a decoded request payload. The operation bus validates the payload
 * against the pinned schema first, but a host may run without that schema, so the codecs still
 * refuse a value of the wrong type with a protocol error instead of a PHP type error.
 */
final class WireInput
{
    /**
     * @return array<array-key, mixed>
     */
    public static function object(mixed $value, string $path): array
    {
        if (! is_array($value) || ($value !== [] && array_is_list($value))) {
            throw self::invalid($path, 'an object');
        }

        return $value;
    }

    /**
     * @param array<array-key, mixed> $data
     *
     * @return array<array-key, mixed>|null
     */
    public static function optionalObject(array $data, string $key, string $path): ?array
    {
        return array_key_exists($key, $data) ? self::object($data[$key], $path . $key) : null;
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function optionalString(array $data, string $key, string $path): ?string
    {
        if (! array_key_exists($key, $data)) {
            return null;
        }

        return is_string($data[$key]) ? $data[$key] : throw self::invalid($path . $key, 'a string');
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function requiredString(array $data, string $key, string $path): string
    {
        return self::optionalString($data, $key, $path) ?? throw self::invalid($path . $key, 'a string');
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function optionalInt(array $data, string $key, string $path): ?int
    {
        if (! array_key_exists($key, $data)) {
            return null;
        }

        return is_int($data[$key]) ? $data[$key] : throw self::invalid($path . $key, 'an integer');
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function requiredInt(array $data, string $key, string $path): int
    {
        return self::optionalInt($data, $key, $path) ?? throw self::invalid($path . $key, 'an integer');
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function optionalBool(array $data, string $key, string $path): ?bool
    {
        if (! array_key_exists($key, $data)) {
            return null;
        }

        return is_bool($data[$key]) ? $data[$key] : throw self::invalid($path . $key, 'a boolean');
    }

    /**
     * @param array<array-key, mixed> $data
     *
     * @return list<mixed>
     */
    public static function optionalList(array $data, string $key, string $path): array
    {
        if (! array_key_exists($key, $data)) {
            return [];
        }

        $value = $data[$key];

        return is_array($value) && array_is_list($value) ? $value : throw self::invalid($path . $key, 'an array');
    }

    /**
     * @param array<array-key, mixed> $data
     *
     * @return list<mixed>
     */
    public static function requiredList(array $data, string $key, string $path): array
    {
        if (! array_key_exists($key, $data)) {
            throw self::invalid($path . $key, 'an array');
        }

        return self::optionalList($data, $key, $path);
    }

    /**
     * @param array<array-key, mixed> $data
     *
     * @return list<string>
     */
    public static function stringList(array $data, string $key, string $path): array
    {
        $strings = [];

        foreach (self::optionalList($data, $key, $path) as $index => $value) {
            $strings[] = is_string($value) ? $value : throw self::invalid(sprintf('%s%s[%d]', $path, $key, $index), 'a string');
        }

        return $strings;
    }

    /**
     * The members of an object that the codec does not model, kept so nothing a platform sent is lost.
     *
     * @param array<array-key, mixed> $data
     * @param list<string>            $known
     *
     * @return array<string, mixed>
     */
    public static function remainder(array $data, array $known): array
    {
        $rest = [];

        foreach ($data as $key => $value) {
            if (! in_array((string) $key, $known, true)) {
                $rest[(string) $key] = $value;
            }
        }

        return $rest;
    }

    private static function invalid(string $path, string $expected): UcpProtocolException
    {
        return new UcpProtocolException(
            ProtocolErrorCode::InvalidRequest,
            sprintf('"%s" must be %s.', rtrim($path, '.'), $expected),
            null,
            null,
            [['path' => '/' . str_replace(['[', ']', '.'], ['/', '', '/'], rtrim($path, '.')), 'content' => sprintf('Expected %s.', $expected)]],
        );
    }
}
