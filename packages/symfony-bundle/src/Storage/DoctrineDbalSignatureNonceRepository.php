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
 *
 * `scope`, `kid` and `signature_hash` hold the key URI, the kid and the nonce through
 * `StorageKey::fit()`: all three are chosen by the platform and have no length limit.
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
            ['tenant' => TenantKey::of($tenantId)] + $this->key($scope, $keyId, $nonce),
        ) !== false;
    }

    public function consume(string $scope, string $keyId, string $nonce, \DateTimeImmutable $expiresAt, ?string $tenantId = null): bool
    {
        try {
            $key = $this->key($scope, $keyId, $nonce);
            $this->connection->insert('ucp_signature_nonces', [
                'tenant_id' => TenantKey::of($tenantId),
                'scope' => $key['scope'],
                'kid' => $key['kid'],
                'signature_hash' => $key['hash'],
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

    /**
     * @return array{scope: string, kid: string, hash: string}
     */
    private function key(string $scope, string $keyId, string $nonce): array
    {
        return [
            'scope' => StorageKey::fit($scope, StorageSchemaDefinition::SHORT_KEY_LENGTH),
            'kid' => StorageKey::fit($keyId, StorageSchemaDefinition::SHORT_KEY_LENGTH),
            'hash' => StorageKey::fit($nonce, StorageSchemaDefinition::SHORT_KEY_LENGTH),
        ];
    }
}
