<?php

declare(strict_types=1);

namespace Ucp\Example\Merchant;

/**
 * Unified environment resolver consulting `getenv()`, `$_ENV`, and `$_SERVER`.
 *
 * Under `php -S`, exported environment variables do not populate `$_ENV` or `$_SERVER` by default,
 * so reading only those superglobals silently drops `APP_ENV=prod` and other conformance flags.
 */
final class Env
{
    public static function get(string $name, ?string $default = null): ?string
    {
        $value = getenv($name);

        if (is_string($value) && $value !== '') {
            return $value;
        }

        $fromEnv = $_ENV[$name] ?? null;

        if (is_string($fromEnv) && $fromEnv !== '') {
            return $fromEnv;
        }

        $fromServer = $_SERVER[$name] ?? null;

        if (is_string($fromServer) && $fromServer !== '') {
            return $fromServer;
        }

        return $default;
    }

    public static function string(string $name, string $default): string
    {
        return self::get($name, $default) ?? $default;
    }

    public static function bool(string $name, bool $default = false): bool
    {
        $raw = self::get($name);

        if ($raw === null) {
            return $default;
        }

        return in_array(strtolower(trim($raw)), ['1', 'true', 'yes', 'on'], true);
    }

    /**
     * @param list<string> $default
     *
     * @return list<string>
     */
    public static function csv(string $name, array $default = []): array
    {
        $raw = self::get($name);

        if ($raw === null) {
            return $default;
        }

        $items = array_values(array_filter(
            array_map('trim', explode(',', $raw)),
            static fn (string $value): bool => $value !== '',
        ));

        return $items !== [] ? $items : $default;
    }
}
