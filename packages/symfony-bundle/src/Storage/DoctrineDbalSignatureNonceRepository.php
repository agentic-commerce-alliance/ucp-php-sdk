<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Storage;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Ucp\Sdk\Repository\SignatureNonceRepositoryInterface;
use Ucp\Sdk\Service\ClockInterface;

final class DoctrineDbalSignatureNonceRepository implements SignatureNonceRepositoryInterface
{
    public function __construct(
        private readonly Connection $connection,
        private readonly ClockInterface $clock,
    ) {
    }

    public function has(string $scope, string $kid, string $signatureHash, ?string $tenantId = null): bool
    {
        return $this->connection->fetchOne(
            'SELECT 1 FROM ucp_signature_nonces WHERE tenant_id = :tenant AND scope = :scope AND kid = :kid AND signature_hash = :hash',
            ['tenant' => TenantKey::of($tenantId), 'scope' => $scope, 'kid' => $kid, 'hash' => $signatureHash],
        ) !== false;
    }

    public function saveIfNew(string $scope, string $kid, string $signatureHash, ?int $createdAt = null, ?string $tenantId = null): bool
    {
        try {
            $this->connection->insert('ucp_signature_nonces', [
                'tenant_id' => TenantKey::of($tenantId),
                'scope' => $scope,
                'kid' => $kid,
                'signature_hash' => $signatureHash,
                'created_at' => $createdAt ?? $this->clock->now()->getTimestamp(),
            ]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    public function purgeExpired(int $olderThanUnixTimestamp): void
    {
        $this->connection->executeStatement(
            'DELETE FROM ucp_signature_nonces WHERE created_at < :threshold',
            ['threshold' => $olderThanUnixTimestamp],
        );
    }
}
