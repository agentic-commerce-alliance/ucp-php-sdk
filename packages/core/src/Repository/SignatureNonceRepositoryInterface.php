<?php

declare(strict_types=1);

namespace Ucp\Sdk\Repository;

interface SignatureNonceRepositoryInterface
{
    public function has(string $scope, string $kid, string $signatureHash, ?string $tenantId = null): bool;

    /**
     * Remembers a signature and says whether it was new. Atomic: of concurrent calls with the
     * same signature, exactly one gets true.
     */
    public function saveIfNew(string $scope, string $kid, string $signatureHash, ?int $createdAt = null, ?string $tenantId = null): bool;

    /**
     * Deletes signatures remembered before the timestamp, for every tenant.
     */
    public function purgeExpired(int $olderThanUnixTimestamp): void;
}
