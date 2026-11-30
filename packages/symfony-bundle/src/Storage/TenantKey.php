<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Storage;

/**
 * How a nullable tenant id becomes a primary key part: `null` is stored as the empty string,
 * because a NULL in a key column would make rows unique-by-accident on every database.
 *
 * @internal
 */
final class TenantKey
{
    public const MAX_LENGTH = 128;

    public static function of(?string $tenantId): string
    {
        $tenant = $tenantId ?? '';
        if (strlen($tenant) > self::MAX_LENGTH) {
            throw new \InvalidArgumentException(sprintf('A tenant id must not exceed %d bytes.', self::MAX_LENGTH));
        }

        return $tenant;
    }
}
