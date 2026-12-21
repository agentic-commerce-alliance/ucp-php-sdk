<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Storage;

use Doctrine\DBAL\Connection;
use Ucp\Sdk\Repository\ManagedSigningKeyRepositoryInterface;
use Ucp\Sdk\Repository\Record\SigningKeyRecord;
use Ucp\Sdk\Repository\Record\SigningKeyStatus;

/** Private keys are sealed with the key's tenant and kid as context. */
final class DoctrineDbalSigningKeyRepository implements ManagedSigningKeyRepositoryInterface
{
    private const COLUMNS = 'kid, public_key_pem, private_key_pem, algorithm, key_type, key_use, status, curve, created_at, retire_at';

    public function __construct(
        private readonly Connection $connection,
        private readonly SecretEncryptorInterface $secretEncryptor,
    ) {
    }

    public function save(SigningKeyRecord $key, ?string $tenantId = null): void
    {
        $tenant = TenantKey::of($tenantId);

        Upsert::row($this->connection, 'ucp_signing_keys', [
            'tenant_id' => $tenant,
            'kid' => $key->kid,
            'public_key_pem' => $key->publicKeyPem,
            'private_key_pem' => $this->secretEncryptor->encrypt($key->privateKeyPem, $this->context($tenant, $key->kid)),
            'algorithm' => $key->algorithm,
            'key_type' => $key->keyType,
            'key_use' => $key->use,
            'status' => $key->status->value,
            'curve' => $key->curve,
            'created_at' => $key->createdAt,
            'retire_at' => $key->retireAt,
        ], ['tenant_id', 'kid']);
    }

    public function find(string $kid, ?string $tenantId = null): ?SigningKeyRecord
    {
        $tenant = TenantKey::of($tenantId);
        $row = $this->connection->fetchAssociative(
            'SELECT ' . self::COLUMNS . ' FROM ucp_signing_keys WHERE tenant_id = :tenant AND kid = :kid',
            ['tenant' => $tenant, 'kid' => $kid],
        );

        return $row === false ? null : $this->hydrate($row, $tenant);
    }

    public function delete(string $kid, ?string $tenantId = null): bool
    {
        return $this->connection->executeStatement(
            'DELETE FROM ucp_signing_keys WHERE tenant_id = :tenant AND kid = :kid',
            ['tenant' => TenantKey::of($tenantId), 'kid' => $kid],
        ) > 0;
    }

    public function all(?string $tenantId = null): array
    {
        $tenant = TenantKey::of($tenantId);

        return $this->hydrateAll($this->connection->fetchAllAssociative(
            'SELECT ' . self::COLUMNS . ' FROM ucp_signing_keys WHERE tenant_id = :tenant ORDER BY kid ASC',
            ['tenant' => $tenant],
        ), $tenant);
    }

    public function active(?string $tenantId = null): array
    {
        $tenant = TenantKey::of($tenantId);

        return $this->hydrateAll($this->connection->fetchAllAssociative(
            'SELECT ' . self::COLUMNS . ' FROM ucp_signing_keys WHERE tenant_id = :tenant AND status IN (:active, :retiring) ORDER BY kid ASC',
            ['tenant' => $tenant, 'active' => SigningKeyStatus::Active->value, 'retiring' => SigningKeyStatus::Retiring->value],
        ), $tenant);
    }

    public function purgeRetired(int $olderThanUnixTimestamp): void
    {
        $this->connection->executeStatement(
            'DELETE FROM ucp_signing_keys WHERE status = :status AND retire_at IS NOT NULL AND retire_at < :threshold',
            ['status' => SigningKeyStatus::Retired->value, 'threshold' => $olderThanUnixTimestamp],
        );
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<SigningKeyRecord>
     */
    private function hydrateAll(array $rows, string $tenant): array
    {
        return array_map(fn (array $row): SigningKeyRecord => $this->hydrate($row, $tenant), $rows);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row, string $tenant): SigningKeyRecord
    {
        $kid = Row::string($row, 'kid');

        return new SigningKeyRecord(
            $kid,
            Row::string($row, 'public_key_pem'),
            $this->secretEncryptor->decrypt(Row::string($row, 'private_key_pem'), $this->context($tenant, $kid)),
            Row::string($row, 'algorithm'),
            Row::string($row, 'key_type'),
            Row::string($row, 'key_use'),
            SigningKeyStatus::from(Row::string($row, 'status')),
            isset($row['curve']) ? Row::string($row, 'curve') : null,
            isset($row['created_at']) ? Row::int($row, 'created_at') : null,
            isset($row['retire_at']) ? Row::int($row, 'retire_at') : null,
        );
    }

    private function context(string $tenant, string $kid): string
    {
        return $tenant . "\0" . $kid;
    }
}
