<?php

declare(strict_types=1);

namespace Ucp\Sdk\Internal;

/**
 * Reads request JSON without losing the difference between `{}` and `[]`.
 *
 * `json_decode($raw, true)` turns both into `[]`, and `json_encode([])` writes `[]`, so an empty
 * object member fails a schema's `type: object` after a round trip. Transport bindings decode
 * once with objects kept, validate that form, and give wire decoders the associative arrays
 * {@see self::objectToArray()} derives from it.
 *
 * @internal
 */
final class WireJson
{
    /**
     * @throws \JsonException
     */
    public static function decode(string $raw): mixed
    {
        return json_decode($raw, false, 512, \JSON_THROW_ON_ERROR);
    }

    /**
     * The same value `json_decode($raw, true)` would have produced.
     *
     * @return array<array-key, mixed>
     */
    public static function objectToArray(\stdClass $object): array
    {
        return array_map(self::toArray(...), get_object_vars($object));
    }

    private static function toArray(mixed $value): mixed
    {
        if ($value instanceof \stdClass) {
            return self::objectToArray($value);
        }

        return is_array($value) ? array_map(self::toArray(...), $value) : $value;
    }
}
