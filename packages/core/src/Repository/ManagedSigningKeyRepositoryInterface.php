<?php

declare(strict_types=1);

namespace Ucp\Sdk\Repository;

use Ucp\Sdk\Repository\Record\SigningKeyRecord;

/**
 * The merchant's own signing keys. Every method is scoped to `$tenantId`; null is the single
 * default tenant, and a record of one tenant is never visible to another.
 */
interface ManagedSigningKeyRepositoryInterface
{
    public function save(SigningKeyRecord $key, ?string $tenantId = null): void;

    public function find(string $kid, ?string $tenantId = null): ?SigningKeyRecord;

    public function delete(string $kid, ?string $tenantId = null): bool;

    /**
     * @return list<SigningKeyRecord> every key of the tenant, ordered by `kid`
     */
    public function all(?string $tenantId = null): array;

    /**
     * The keys that are still published: active and retiring ones.
     *
     * @return list<SigningKeyRecord> ordered by `kid`
     */
    public function active(?string $tenantId = null): array;

    /**
     * Deletes retired keys whose `retireAt` lies before the timestamp, for every tenant.
     */
    public function purgeRetired(int $olderThanUnixTimestamp): void;
}
