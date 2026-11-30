<?php

declare(strict_types=1);

namespace Ucp\Sdk\Internal;

/**
 * The one place the SDK encodes JSON for the wire, so every renderer escapes the same way.
 *
 * @internal
 */
final class Json
{
    private const FLAGS = \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR | \JSON_PRESERVE_ZERO_FRACTION;

    public static function encode(mixed $value): string
    {
        return json_encode($value, self::FLAGS);
    }
}
