<?php

declare(strict_types=1);

namespace Ucp\Sdk\Repository;

use Ucp\Sdk\Repository\Record\CachedDocument;

/**
 * Cache of platform profiles, keyed by profile URI.
 *
 * `find()` returns stale entries too and leaves the freshness decision to the caller
 * ({@see CachedDocument::isFresh()}): the fetcher needs the stale entry's validator to
 * revalidate with `If-None-Match`, and may serve it when the platform is unreachable.
 */
interface PlatformProfileCacheRepositoryInterface
{
    /**
     * Stores the entry. An adapter may bound the cache and evict the entries that expire first.
     */
    public function save(CachedDocument $document, ?string $tenantId = null): void;

    public function find(string $uri, ?string $tenantId = null): ?CachedDocument;

    public function delete(string $uri, ?string $tenantId = null): bool;

    /**
     * Deletes entries that expired before the timestamp, for every tenant.
     */
    public function purgeExpired(int $olderThanUnixTimestamp): void;
}
