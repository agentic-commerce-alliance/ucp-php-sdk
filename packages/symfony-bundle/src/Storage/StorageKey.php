<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Storage;

/**
 * How a value a peer chose becomes a key column value: unchanged when it fits the column, its
 * SHA-256 digest behind a `sha256:` prefix (71 bytes) when it does not.
 *
 * Key URIs, kids, nonces, resource ids and profile URIs have no length limit in the protocol, and a
 * value longer than its column is a driver error on MySQL, MariaDB and PostgreSQL, not a duplicate.
 * A value that fits is stored as before, so rows written by an earlier version keep matching. A
 * stored digest cannot be confused with another value: it would take a SHA-256 preimage, and a
 * profile URI cannot start with `sha256:` because it must be an `http` or `https` URL.
 *
 * The limit is in bytes, which keeps a value within a column sized in characters on every
 * platform.
 *
 * @internal
 */
final class StorageKey
{
    public const DIGEST_PREFIX = 'sha256:';

    public static function fit(string $value, int $maxBytes): string
    {
        if (strlen($value) <= $maxBytes) {
            return $value;
        }

        return self::DIGEST_PREFIX . hash('sha256', $value);
    }
}
