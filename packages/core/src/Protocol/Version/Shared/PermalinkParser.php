<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol\Version\Shared;

use Ucp\Sdk\Domain\Capability\PermalinkIntent;
use Ucp\Sdk\Domain\Capability\PermalinkItem;

/**
 * Parses what a browser sent to the permalink endpoint into a {@see PermalinkIntent}, following
 * `permalink.openapi.json`: a compact `item_id_token:quantity` path, query parameters that name
 * UCP field paths, and the one control parameter `continue_to`.
 *
 * Identical in every pinned version (the 2026-04-08 and 2026-08-25 permalink schema and binding
 * are byte-identical), so the version codecs delegate here.
 */
final class PermalinkParser
{
    private const ITEM_PATTERN = '/^(?:[A-Za-z0-9._-]+|~[A-Za-z0-9_-]+):[1-9][0-9]*(?:,(?:[A-Za-z0-9._-]+|~[A-Za-z0-9_-]+):[1-9][0-9]*)*$/';

    private const UNSAFE_DESTINATION = '/[\\\\\x00-\x20\x7f]/';

    /**
     * @param string $itemsPath the path below the endpoint without a leading slash, `''` for the no-item route
     * @param string $rawQuery  the raw query string without `?`; parsed here because `parse_str` rewrites `.` and `[`
     *
     * @throws PermalinkMalformedException
     */
    public function parse(string $itemsPath, string $rawQuery): PermalinkIntent
    {
        $fields = $this->fields($rawQuery);
        $continueTo = $fields['continue_to'] ?? null;
        unset($fields['continue_to']);

        return new PermalinkIntent(
            $this->items($itemsPath),
            $fields,
            $continueTo === null ? null : $this->destination($continueTo),
        );
    }

    /**
     * @return list<PermalinkItem>
     */
    private function items(string $path): array
    {
        if ($path === '') {
            return [];
        }

        if (preg_match(self::ITEM_PATTERN, $path) !== 1) {
            throw new PermalinkMalformedException('The compact item path is malformed.');
        }

        $items = [];
        foreach (explode(',', $path) as $pair) {
            [$token, $quantity] = explode(':', $pair, 2);
            $items[] = new PermalinkItem($this->identifier($token), (int) $quantity);
        }

        return $items;
    }

    private function identifier(string $token): string
    {
        if (! str_starts_with($token, '~')) {
            return $token;
        }

        $decoded = base64_decode(strtr(substr($token, 1), '-_', '+/'), true);
        if ($decoded === false || $decoded === '' || ! mb_check_encoding($decoded, 'UTF-8')) {
            throw new PermalinkMalformedException('An item identifier is not valid base64url of UTF-8.');
        }

        return $decoded;
    }

    /**
     * @return array<string, string>
     */
    private function fields(string $rawQuery): array
    {
        $fields = [];
        foreach ($rawQuery === '' ? [] : explode('&', $rawQuery) as $pair) {
            if ($pair === '') {
                continue;
            }

            [$name, $value] = array_pad(explode('=', $pair, 2), 2, '');
            $name = ltrim(urldecode($name), '/');
            if ($name === '' || isset($fields[$name])) {
                throw new PermalinkMalformedException('A permalink query field is empty or repeated.');
            }

            $fields[$name] = urldecode($value);
        }

        return $fields;
    }

    private function destination(string $value): string
    {
        if (preg_match('#^/(?!/)#', $value) !== 1 || preg_match(self::UNSAFE_DESTINATION, $value) === 1) {
            throw new PermalinkMalformedException('continue_to must be a root-relative path.');
        }

        // A second decoding round exposes `%2F%2Fhost` and `%5C` smuggled past the first.
        $twice = rawurldecode($value);
        if (str_starts_with($twice, '//') || preg_match(self::UNSAFE_DESTINATION, $twice) === 1) {
            throw new PermalinkMalformedException('continue_to hides an unsafe destination behind percent-encoding.');
        }

        return $this->withoutDotSegments($value);
    }

    private function withoutDotSegments(string $value): string
    {
        $query = '';
        $queryAt = strpos($value, '?');
        if ($queryAt !== false) {
            $query = substr($value, $queryAt);
            $value = substr($value, 0, $queryAt);
        }

        $kept = [];
        foreach (explode('/', substr($value, 1)) as $segment) {
            if ($segment === '..') {
                array_pop($kept);
            } elseif ($segment !== '' && $segment !== '.') {
                $kept[] = $segment;
            }
        }

        $path = '/' . implode('/', $kept);

        return ($kept !== [] && str_ends_with($value, '/') ? $path . '/' : $path) . $query;
    }
}
