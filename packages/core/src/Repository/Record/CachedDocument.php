<?php

declare(strict_types=1);

namespace Ucp\Sdk\Repository\Record;

/**
 * A fetched JSON document (a platform profile or an agent key directory) with the freshness
 * information the fetcher needs. Stored as received so a cache hit does not depend on how the
 * current model classes serialize.
 */
final class CachedDocument
{
    /**
     * @param string $payload the document's JSON text
     * @param int $expiresAt Unix timestamp after which the entry is stale
     * @param string|null $etag the origin's validator, for `If-None-Match` revalidation
     */
    public function __construct(
        public readonly string $uri,
        public readonly string $payload,
        public readonly int $expiresAt,
        public readonly ?string $etag = null,
    ) {
    }

    public function isFresh(int $now): bool
    {
        return $this->expiresAt >= $now;
    }
}
