<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Storage;

use Doctrine\DBAL\Connection;
use Ucp\Sdk\Repository\Record\CachedDocument;

/**
 * What the profile cache and the agent key directory cache share: one row per tenant and URI,
 * optionally bounded in size. The URI comes from the platform and is stored through
 * `StorageKey::fit()`.
 *
 * @internal
 */
abstract class AbstractDoctrineDbalDocumentCache
{
    /**
     * @param string   $table      one of the SDK's own cache tables
     * @param int|null $maxEntries the size of the cache per tenant; null keeps it unbounded. The
     *                             specification asks for a bounded cache so that discovery of
     *                             unknown platforms cannot grow storage without limit.
     */
    public function __construct(
        protected readonly Connection $connection,
        private readonly string $table,
        private readonly ?int $maxEntries = null,
    ) {
    }

    public function save(CachedDocument $document, ?string $tenantId = null): void
    {
        $tenant = TenantKey::of($tenantId);
        $uri = self::uriKey($document->uri);

        $inserted = Upsert::row($this->connection, $this->table, [
            'tenant_id' => $tenant,
            'uri' => $uri,
            'payload' => $document->payload,
            'expires_at' => $document->expiresAt,
            'etag' => $document->etag,
        ], ['tenant_id', 'uri']);

        if ($inserted) {
            $this->evictOverflow($tenant, $uri);
        }
    }

    public function find(string $uri, ?string $tenantId = null): ?CachedDocument
    {
        $row = $this->connection->fetchAssociative(
            'SELECT payload, expires_at, etag FROM ' . $this->table . ' WHERE tenant_id = :tenant AND uri = :uri',
            ['tenant' => TenantKey::of($tenantId), 'uri' => self::uriKey($uri)],
        );
        if ($row === false) {
            return null;
        }

        return new CachedDocument(
            $uri,
            Row::string($row, 'payload'),
            Row::int($row, 'expires_at'),
            isset($row['etag']) && $row['etag'] !== '' ? Row::string($row, 'etag') : null,
        );
    }

    public function delete(string $uri, ?string $tenantId = null): bool
    {
        return $this->connection->delete($this->table, ['tenant_id' => TenantKey::of($tenantId), 'uri' => self::uriKey($uri)]) > 0;
    }

    public function purgeExpired(int $olderThanUnixTimestamp): void
    {
        $this->connection->executeStatement(
            'DELETE FROM ' . $this->table . ' WHERE expires_at < :threshold',
            ['threshold' => $olderThanUnixTimestamp],
        );
    }

    /**
     * Keeps the tenant's entries at `$maxEntries` by dropping the ones that expire first, the entry
     * just written excepted. An entry only stays stale while nobody asks for it, since a request
     * under a free budget writes it back fresh, so the oldest expiry is the closest a table comes
     * to least recently used, the eviction the specification gives as its example.
     */
    private function evictOverflow(string $tenant, string $keep): void
    {
        if ($this->maxEntries === null) {
            return;
        }

        $overflow = Row::toInt($this->connection->fetchOne(
            'SELECT COUNT(*) FROM ' . $this->table . ' WHERE tenant_id = :tenant',
            ['tenant' => $tenant],
        )) - $this->maxEntries;
        if ($overflow <= 0) {
            return;
        }

        $evicted = $this->connection->fetchFirstColumn(
            'SELECT uri FROM ' . $this->table . ' WHERE tenant_id = :tenant AND uri <> :keep ORDER BY expires_at ASC, uri ASC LIMIT ' . $overflow,
            ['tenant' => $tenant, 'keep' => $keep],
        );
        foreach ($evicted as $uri) {
            $this->connection->delete($this->table, ['tenant_id' => $tenant, 'uri' => Row::toString($uri)]);
        }
    }

    private static function uriKey(string $uri): string
    {
        return StorageKey::fit($uri, StorageSchemaDefinition::URI_LENGTH);
    }
}
