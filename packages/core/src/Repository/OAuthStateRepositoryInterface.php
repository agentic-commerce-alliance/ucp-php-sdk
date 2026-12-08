<?php

declare(strict_types=1);

namespace Ucp\Sdk\Repository;

use Ucp\Sdk\Repository\Record\OAuthStateRecord;

interface OAuthStateRepositoryInterface
{
    public function save(OAuthStateRecord $state, ?string $tenantId = null): void;

    /**
     * Returns the state behind an authorization code and marks the code used, atomically: of
     * any number of concurrent calls with one code, at most one gets the state. Null for an
     * unknown, expired or already consumed code.
     */
    public function consume(string $code, ?string $tenantId = null): ?OAuthStateRecord;

    /**
     * Deletes codes that expired, or were consumed, before the timestamp, for every tenant.
     */
    public function purgeExpired(int $olderThanUnixTimestamp): void;
}
