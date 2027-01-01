<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Storage;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

/**
 * Update, then insert, then update again if a concurrent writer inserted in between. That is the
 * one upsert shape that behaves the same on SQLite, MySQL, MariaDB and PostgreSQL, none of which
 * share a native upsert syntax.
 *
 * @internal
 */
final class Upsert
{
    /**
     * @param array<string, mixed> $data     every column of the row, key columns included
     * @param list<string>         $keyNames the columns of `$data` that identify the row
     *
     * @return bool true when the row was inserted, false when an existing row was updated
     */
    public static function row(Connection $connection, string $table, array $data, array $keyNames): bool
    {
        $identifier = array_intersect_key($data, array_flip($keyNames));
        $values = array_diff_key($data, $identifier);

        if (self::update($connection, $table, $values, $identifier)) {
            return false;
        }

        try {
            $connection->insert($table, $data);

            return true;
        } catch (UniqueConstraintViolationException) {
            self::update($connection, $table, $values, $identifier);

            return false;
        }
    }

    /**
     * @param array<string, mixed> $values
     * @param array<string, mixed> $identifier
     */
    private static function update(Connection $connection, string $table, array $values, array $identifier): bool
    {
        // MySQL reports 0 affected rows for an update that changed nothing, so a row that already
        // holds these values would be inserted again and fail. The existence check settles it.
        if ($values !== [] && $connection->update($table, $values, $identifier) > 0) {
            return true;
        }

        $where = implode(' AND ', array_map(static fn (string $column): string => $column . ' = :' . $column, array_keys($identifier)));

        return $connection->fetchOne('SELECT 1 FROM ' . $table . ' WHERE ' . $where, $identifier) !== false;
    }
}
