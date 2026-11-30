<?php

declare(strict_types=1);

namespace Ucp\Sdk\Repository;

use Ucp\Sdk\Repository\Record\NegotiationSessionRecord;

interface NegotiationSessionRepositoryInterface
{
    public function save(NegotiationSessionRecord $session, ?string $tenantId = null): void;

    public function find(string $id, ?string $tenantId = null): ?NegotiationSessionRecord;

    public function findByProfileUri(string $platformProfileUri, ?string $tenantId = null): ?NegotiationSessionRecord;

    /**
     * Deletes sessions that expired before the timestamp, for every tenant.
     */
    public function purgeExpired(int $olderThanUnixTimestamp): void;
}
