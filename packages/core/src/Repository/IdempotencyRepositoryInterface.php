<?php

declare(strict_types=1);

namespace Ucp\Sdk\Repository;

use Ucp\Sdk\Repository\Record\IdempotencyKey;
use Ucp\Sdk\Repository\Record\IdempotencyRecord;

/**
 * Idempotency state, unique per `(tenantId, agent profile hash, operation, key)` (#223).
 *
 * A key moves from in flight to completed. The in-flight state is what stops a concurrent
 * duplicate from running the operation a second time while the first is still working.
 */
interface IdempotencyRepositoryInterface
{
    /**
     * Atomically creates an in-flight record for the key.
     *
     * True only when the caller now owns a newly created record. False when a live record
     * exists; the adapter leaves it untouched so the caller can inspect it with {@see find()}.
     * An in-flight record whose owner never finished expires on its own, so a crashed
     * request does not block its key for the full retention period.
     */
    public function claimPending(IdempotencyKey $key, string $fingerprint, ?string $tenantId = null): bool;

    public function find(IdempotencyKey $key, ?string $tenantId = null): ?IdempotencyRecord;

    /**
     * Stores the record as the key's state, replacing an in-flight claim by the completed result.
     */
    public function save(IdempotencyRecord $record, ?string $tenantId = null): void;

    /**
     * Forgets the key, for instance to release a claim whose request failed before it produced
     * a response worth replaying.
     */
    public function delete(IdempotencyKey $key, ?string $tenantId = null): void;

    /**
     * Deletes records that expired before the timestamp, for every tenant.
     */
    public function purgeExpired(int $olderThanUnixTimestamp): void;
}
