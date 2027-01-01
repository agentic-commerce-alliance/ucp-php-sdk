<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Storage;

/**
 * Raised by `SchemaBootstrapper` before it runs any statement when an SDK table exists with a
 * primary key other than the one this SDK version writes against, as every 0.0.x table has.
 *
 * Changing a primary key is not additive, so the bootstrapper cannot do it. Running on with the old
 * key fails later and quietly: a 0.0.10 `ucp_idempotency` keyed on `(idempotency_key)` alone answers
 * a second platform's reuse of the same key with `409 idempotency_conflict`.
 */
final class IncompatibleStorageSchemaException extends \LogicException
{
    private const UPGRADE_GUIDE = 'https://github.com/agentic-commerce-alliance/ucp-php-sdk/blob/main/docs/upgrading-to-v1.md#migration';

    /**
     * @param array<string, array{live: list<string>, expected: list<string>}> $mismatches by table name
     */
    public static function primaryKeys(array $mismatches): self
    {
        $lines = [];
        foreach ($mismatches as $table => $keys) {
            $lines[] = $keys['live'] === []
                ? sprintf('Table %s has no primary key; this SDK version needs (%s).', $table, implode(', ', $keys['expected']))
                : sprintf('Table %s has the primary key (%s); this SDK version needs (%s).', $table, implode(', ', $keys['live']), implode(', ', $keys['expected']));
        }

        return new self(sprintf(
            "%s\nThe bootstrapper never changes a primary key and ran no statement. Migrate the tables as described in %s, then bootstrap again.",
            implode("\n", $lines),
            self::UPGRADE_GUIDE,
        ));
    }
}
