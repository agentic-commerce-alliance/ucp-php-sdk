<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Bridge;

/**
 * Matches an HTTP `Origin` header against an allowlist of origins or host patterns (`https://host`,
 * `host`, or `*.domain`), and renders CSP `frame-ancestors` source expressions.
 *
 * @internal
 */
final class OriginMatcher
{
    /**
     * @param list<string> $allowed
     */
    public static function matches(string $origin, array $allowed): bool
    {
        $parsed = parse_url($origin);

        if (! is_array($parsed) || ! isset($parsed['scheme'], $parsed['host'])) {
            return false;
        }

        $originScheme = strtolower((string) $parsed['scheme']);
        $originHost = strtolower((string) $parsed['host']);
        $originPort = isset($parsed['port']) ? (int) $parsed['port'] : null;

        foreach ($allowed as $entry) {
            if (self::entryMatches($originScheme, $originHost, $originPort, trim($entry))) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<string> $allowed
     */
    public static function frameAncestorsPolicy(array $allowed): string
    {
        $sources = ["'self'"];

        foreach ($allowed as $entry) {
            $trimmed = trim($entry);

            if ($trimmed === '') {
                continue;
            }

            if (str_starts_with($trimmed, 'https://') || str_starts_with($trimmed, 'http://')) {
                $sources[] = rtrim($trimmed, '/');
            } else {
                $sources[] = 'https://' . ltrim($trimmed, '/');
            }
        }

        return 'frame-ancestors ' . implode(' ', array_values(array_unique($sources)));
    }

    private static function entryMatches(string $scheme, string $host, ?int $port, string $entry): bool
    {
        if ($entry === '') {
            return false;
        }

        if (str_contains($entry, '://')) {
            $parts = parse_url($entry);

            if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
                return false;
            }

            $entryScheme = strtolower((string) $parts['scheme']);
            $entryHost = strtolower((string) $parts['host']);
            $entryPort = isset($parts['port']) ? (int) $parts['port'] : null;

            return $scheme === $entryScheme && $port === $entryPort && self::hostMatches($host, $entryHost);
        }

        return self::hostMatches($host, strtolower($entry));
    }

    private static function hostMatches(string $host, string $pattern): bool
    {
        if (str_starts_with($pattern, '*.')) {
            $suffix = substr($pattern, 1);

            return str_ends_with($host, $suffix) && strlen($host) > strlen($suffix);
        }

        return $host === $pattern;
    }
}
