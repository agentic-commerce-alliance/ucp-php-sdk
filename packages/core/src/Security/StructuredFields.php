<?php

declare(strict_types=1);

namespace Ucp\Sdk\Security;

use Ucp\Sdk\Security\Exception\SignatureInvalidException;

/**
 * The slice of RFC 8941 Structured Fields that HTTP message signatures need: splitting a
 * dictionary or inner list while honouring quotes and parentheses, and reading parameters.
 *
 * @internal
 */
final class StructuredFields
{
    private const PARAMETER = '/;([a-z*][a-z0-9_.*-]*)(?:=("(?:[^"\\\\]|\\\\.)*"|[^;\s"]+))?/';

    /**
     * @return non-empty-list<string> the members of a dictionary, trimmed
     */
    public static function splitDictionary(string $value): array
    {
        return array_map(static function (string $member): string {
            $member = trim($member);
            if ($member === '') {
                throw new SignatureInvalidException('A structured dictionary has an empty member.');
            }

            return $member;
        }, self::split($value, ','));
    }

    /**
     * @return list<string> the space separated items of an inner list
     */
    public static function splitInnerList(string $inner): array
    {
        return array_values(array_filter(self::split($inner, ' '), static fn (string $item): bool => $item !== ''));
    }

    /**
     * Parses `;name=value` parameters. A bare name is `true`. Values stay as written, quotes
     * included, so a caller can tell the string `"123"` from the integer `123`.
     *
     * @return array<string, string|true>
     */
    public static function parseParameters(string $raw): array
    {
        $consumed = 0;
        $parameters = [];
        if (preg_match_all(self::PARAMETER, $raw, $matches, PREG_SET_ORDER) !== false) {
            foreach ($matches as $match) {
                $consumed += strlen($match[0]);
                $parameters[$match[1]] = isset($match[2]) ? $match[2] : true;
            }
        }

        if ($consumed !== strlen($raw)) {
            throw new SignatureInvalidException(sprintf('Malformed structured field parameters "%s".', $raw));
        }

        return $parameters;
    }

    /**
     * @return string|null the content of a quoted string, null when the value is not one
     */
    public static function unquote(string $value): ?string
    {
        if (strlen($value) >= 2 && $value[0] === '"' && str_ends_with($value, '"')) {
            return stripslashes(substr($value, 1, -1));
        }

        return null;
    }

    /**
     * @return non-empty-list<string>
     */
    private static function split(string $value, string $separator): array
    {
        $parts = [];
        $current = '';
        $depth = 0;
        $length = strlen($value);

        for ($i = 0; $i < $length; ++$i) {
            $char = $value[$i];

            if ($char === '"') {
                $end = self::endOfString($value, $i);
                $current .= substr($value, $i, $end - $i + 1);
                $i = $end;

                continue;
            }

            if ($char === $separator && $depth === 0) {
                $parts[] = $current;
                $current = '';

                continue;
            }

            $depth += match ($char) {
                '(' => 1,
                ')' => -1,
                default => 0,
            };
            $current .= $char;
        }

        if ($depth !== 0) {
            throw new SignatureInvalidException('A structured field has an unterminated string or list.');
        }

        $parts[] = $current;

        return $parts;
    }

    /**
     * The offset of the quote that closes the string opened at $start.
     */
    private static function endOfString(string $value, int $start): int
    {
        $length = strlen($value);
        for ($i = $start + 1; $i < $length; ++$i) {
            if ($value[$i] === '\\') {
                ++$i;
            } elseif ($value[$i] === '"') {
                return $i;
            }
        }

        throw new SignatureInvalidException('A structured field has an unterminated string or list.');
    }
}
