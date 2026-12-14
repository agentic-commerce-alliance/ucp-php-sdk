<?php

declare(strict_types=1);

namespace Ucp\Sdk\Repository;

use Ucp\Sdk\Repository\Record\CachedDocument;

/**
 * Cache of the key directories fetched from `Signature-Agent` URLs, keyed by directory URI.
 *
 * Separate from the profile cache: the two documents come from different URLs, expire on
 * different schedules and answer different questions, so evicting a profile must not drop an
 * agent's keys. Like the profile cache, `find()` returns stale entries.
 */
interface AgentKeyDirectoryCacheRepositoryInterface
{
    public function save(CachedDocument $document, ?string $tenantId = null): void;

    public function find(string $uri, ?string $tenantId = null): ?CachedDocument;

    public function delete(string $uri, ?string $tenantId = null): bool;

    /**
     * Deletes entries that expired before the timestamp, for every tenant.
     */
    public function purgeExpired(int $olderThanUnixTimestamp): void;
}
