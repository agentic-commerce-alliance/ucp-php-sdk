<?php

declare(strict_types=1);

namespace Ucp\Sdk\Internal\Config;

/**
 * Constructor-time validation shared by the configuration value objects.
 *
 * A value object that can be built in an invalid state pushes the failure to the first request
 * that happens to read the bad value, so every rule is checked where the value is created.
 *
 * @internal
 */
final class ConfigAssert
{
    private function __construct()
    {
    }

    public static function atLeast(int $value, int $minimum, string $name): void
    {
        if ($value < $minimum) {
            throw new \InvalidArgumentException(sprintf('%s must be at least %d, %d given.', $name, $minimum, $value));
        }
    }

    public static function positive(int $value, string $name): void
    {
        self::atLeast($value, 1, $name);
    }

    public static function nonEmpty(string $value, string $name): void
    {
        if (trim($value) === '') {
            throw new \InvalidArgumentException(sprintf('%s must not be empty.', $name));
        }
    }

    /**
     * @param array<array-key, mixed> $values
     */
    public static function listOfNonEmptyStrings(array $values, string $name): void
    {
        foreach ($values as $value) {
            if (! is_string($value) || trim($value) === '') {
                throw new \InvalidArgumentException(sprintf('%s must contain only non-empty strings.', $name));
            }
        }
    }

    /**
     * An absolute http(s) URL with a host, no credentials, query or fragment, and no trailing slash.
     */
    public static function baseUri(string $value, string $name): void
    {
        $parts = parse_url($value);
        $scheme = is_array($parts) ? ($parts['scheme'] ?? '') : '';

        if (
            $parts === false
            || ! in_array($scheme, ['http', 'https'], true)
            || ($parts['host'] ?? '') === ''
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['query'])
            || isset($parts['fragment'])
        ) {
            throw new \InvalidArgumentException(sprintf('%s must be an absolute http(s) URL without credentials, query or fragment, "%s" given.', $name, $value));
        }

        if (str_ends_with($value, '/')) {
            throw new \InvalidArgumentException(sprintf('%s must not end with a slash, "%s" given.', $name, $value));
        }
    }

    public static function isoDuration(string $value, string $name): void
    {
        try {
            new \DateInterval($value);
        } catch (\Exception) {
            throw new \InvalidArgumentException(sprintf('%s must be an ISO 8601 duration such as "P30D", "%s" given.', $name, $value));
        }
    }
}
