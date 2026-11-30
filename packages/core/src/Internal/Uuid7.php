<?php

declare(strict_types=1);

namespace Ucp\Sdk\Internal;

/**
 * RFC 9562 UUID version 7: a 48-bit Unix millisecond timestamp followed by random bits, so ids
 * sort by creation time. Core has no UUID package, and `random_bytes` is all this needs.
 */
final class Uuid7
{
    public const PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/i';

    public static function generate(\DateTimeImmutable $now): string
    {
        $milliseconds = (int) $now->format('Uv');
        $bytes = substr(pack('J', $milliseconds), 2) . random_bytes(10);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x70);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $hex = bin2hex($bytes);

        return sprintf('%s-%s-%s-%s-%s', substr($hex, 0, 8), substr($hex, 8, 4), substr($hex, 12, 4), substr($hex, 16, 4), substr($hex, 20, 12));
    }

    public static function isValid(string $value): bool
    {
        return preg_match(self::PATTERN, $value) === 1;
    }
}
