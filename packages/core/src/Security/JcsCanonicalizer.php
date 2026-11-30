<?php

declare(strict_types=1);

namespace Ucp\Sdk\Security;

/**
 * JSON Canonicalization Scheme, RFC 8785.
 *
 * Objects have their members sorted by the UTF-16 code units of the key, strings are escaped
 * as minimally as JSON allows, and numbers are written the way ECMAScript's `Number.prototype
 * .toString` writes them. A PHP `array` that is a list becomes a JSON array and any other
 * `array` or a `\stdClass` becomes an object; an empty `array` is an array, so decode with
 * {@see self::canonicalizeJson()} when an empty object must stay one.
 */
final class JcsCanonicalizer
{
    private const MAX_EXACT_INTEGER = 9007199254740992;

    /**
     * @throws \JsonException when the input is not valid JSON
     */
    public function canonicalizeJson(string $json): string
    {
        return $this->canonicalize(json_decode($json, false, 512, JSON_THROW_ON_ERROR));
    }

    public function canonicalize(mixed $value): string
    {
        if ($value === null) {
            return 'null';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (is_int($value)) {
            return abs($value) <= self::MAX_EXACT_INTEGER ? (string) $value : $this->number((float) $value);
        }

        if (is_float($value)) {
            return $this->number($value);
        }

        if (is_string($value)) {
            return $this->string($value);
        }

        if (is_array($value) && array_is_list($value)) {
            return '[' . implode(',', array_map($this->canonicalize(...), $value)) . ']';
        }

        if (is_array($value) || $value instanceof \stdClass) {
            return $this->object($value instanceof \stdClass ? get_object_vars($value) : $value);
        }

        throw new \InvalidArgumentException(sprintf('Cannot canonicalize a value of type %s.', get_debug_type($value)));
    }

    /**
     * @param array<array-key, mixed> $members
     */
    private function object(array $members): string
    {
        $keys = array_map(static fn (int|string $key): string => (string) $key, array_keys($members));
        usort($keys, fn (string $a, string $b): int => $this->compareUnits($this->utf16($a), $this->utf16($b)));

        $out = [];
        foreach ($keys as $key) {
            $out[] = $this->string($key) . ':' . $this->canonicalize($members[$key] ?? $members[(int) $key] ?? null);
        }

        return '{' . implode(',', $out) . '}';
    }

    /**
     * Lexicographic comparison. PHP's `<=>` on arrays orders by length first, which would put
     * every surrogate pair after every single code unit regardless of value.
     *
     * @param list<int> $a
     * @param list<int> $b
     */
    private function compareUnits(array $a, array $b): int
    {
        $shared = min(count($a), count($b));
        for ($i = 0; $i < $shared; ++$i) {
            if ($a[$i] !== $b[$i]) {
                return $a[$i] <=> $b[$i];
            }
        }

        return count($a) <=> count($b);
    }

    /**
     * @return list<int> the UTF-16 code units of a UTF-8 string
     */
    private function utf16(string $value): array
    {
        $units = [];
        foreach ($this->codePoints($value) as $point) {
            if ($point >= 0x10000) {
                $point -= 0x10000;
                $units[] = 0xD800 + ($point >> 10);
                $units[] = 0xDC00 + ($point & 0x3FF);
            } else {
                $units[] = $point;
            }
        }

        return $units;
    }

    /**
     * @return list<int>
     */
    private function codePoints(string $value): array
    {
        if (preg_match('//u', $value) !== 1) {
            throw new \InvalidArgumentException('JCS requires valid UTF-8.');
        }

        $points = [];
        $length = strlen($value);
        for ($i = 0; $i < $length;) {
            $byte = ord($value[$i]);
            $size = $byte < 0x80 ? 1 : ($byte < 0xE0 ? 2 : ($byte < 0xF0 ? 3 : 4));
            $point = $size === 1 ? $byte : $byte & (0xFF >> ($size + 1));
            for ($j = 1; $j < $size; ++$j) {
                $point = ($point << 6) | (ord($value[$i + $j]) & 0x3F);
            }

            $points[] = $point;
            $i += $size;
        }

        return $points;
    }

    private function string(string $value): string
    {
        if (preg_match('//u', $value) !== 1) {
            throw new \InvalidArgumentException('JCS requires valid UTF-8.');
        }

        $escaped = preg_replace_callback(
            '/["\\\\\x00-\x1f]/',
            static fn (array $match): string => match ($match[0]) {
                '"' => '\\"',
                '\\' => '\\\\',
                "\x08" => '\\b',
                "\x09" => '\\t',
                "\x0a" => '\\n',
                "\x0c" => '\\f',
                "\x0d" => '\\r',
                default => sprintf('\\u%04x', ord($match[0])),
            },
            $value,
        );

        return '"' . $escaped . '"';
    }

    /**
     * ECMAScript Number::toString (ECMA-262 7.1.12.1) for a finite double.
     */
    private function number(float $value): string
    {
        if (! is_finite($value)) {
            throw new \InvalidArgumentException('JCS cannot represent NaN or infinity.');
        }

        if ($value === 0.0) {
            return '0';
        }

        $sign = $value < 0 ? '-' : '';
        $value = abs($value);

        // The shortest digit string that reads back as the same double.
        for ($precision = 0; $precision <= 16; ++$precision) {
            $formatted = sprintf('%.' . $precision . 'e', $value);
            if ((float) $formatted === $value) {
                break;
            }
        }

        [$mantissa, $exponent] = explode('e', $formatted);
        $digits = rtrim(str_replace('.', '', $mantissa), '0');
        $digits = $digits === '' ? '0' : $digits;
        $k = strlen($digits);
        $n = (int) $exponent + 1;

        if ($k <= $n && $n <= 21) {
            return $sign . $digits . str_repeat('0', $n - $k);
        }

        if (0 < $n && $n <= 21) {
            return $sign . substr($digits, 0, $n) . '.' . substr($digits, $n);
        }

        if (-6 < $n && $n <= 0) {
            return $sign . '0.' . str_repeat('0', -$n) . $digits;
        }

        $exp = $n - 1;
        $suffix = 'e' . ($exp < 0 ? '-' : '+') . abs($exp);

        return $sign . ($k === 1 ? $digits : $digits[0] . '.' . substr($digits, 1)) . $suffix;
    }
}
