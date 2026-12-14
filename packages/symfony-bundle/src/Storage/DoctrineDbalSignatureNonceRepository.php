<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Storage;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Ucp\Sdk\Repository\SignatureNonceRepositoryInterface;
use Ucp\Sdk\Service\ClockInterface;

/**
 * `created_at` is when the nonce was first seen and `expires_at` when it may be forgotten.
 *
 * A row written before `expires_at` existed has it null. Such a row is purged by its
 * `created_at` with the retention those rows were written for.
 */
final class DoctrineDbalSignatureNonceRepository implements SignatureNonceRepositoryInterface
{
    private const LEGACY_RETENTION_SECONDS = 600;

    public function __construct(
        private readonly Connection $connection,
        private readonly ClockInterface $clock,
    ) {
    }

    public function has(string $scope, string $keyId, string $nonce, ?string $tenantId = null): bool
    {
        return $this->connection->fetchOne(
            'SELECT 1 FROM ucp_signature_nonces WHERE tenant_id = :tenant AND scope = :scope AND kid = :kid AND signature_hash = :hash',
            ['tenant' => TenantKey::of($tenantId), 'scope' => $scope, 'kid' => $keyId, 'hash' => $nonce],
        ) !== false;
    }

    public function consume(string $scope, string $keyId, string $nonce, \DateTimeImmutable $expiresAt, ?string $tenantId = null): bool
    {
        try {
            $this->connection->insert('ucp_signature_nonces', [
                'tenant_id' => TenantKey::of($tenantId),
                'scope' => $scope,
                'kid' => $keyId,
                'signature_hash' => $nonce,
                'created_at' => $this->clock->now()->getTimestamp(),
                'expires_at' => $expiresAt->getTimestamp(),
            ]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    public function purgeExpired(int $nowUnixTimestamp): void
    {
        $this->connection->executeStatement(
            'DELETE FROM ucp_signature_nonces WHERE expires_at < :now OR (expires_at IS NULL AND created_at < :legacy)',
            ['now' => $nowUnixTimestamp, 'legacy' => $nowUnixTimestamp - self::LEGACY_RETENTION_SECONDS],
        );
    }
}
