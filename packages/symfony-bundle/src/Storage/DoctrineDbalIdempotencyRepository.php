<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Storage;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Ucp\Sdk\Repository\IdempotencyRepositoryInterface;
use Ucp\Sdk\Repository\Record\IdempotencyKey;
use Ucp\Sdk\Repository\Record\IdempotencyRecord;
use Ucp\Sdk\Repository\Record\IdempotencyStatus;
use Ucp\Sdk\Service\ClockInterface;

/**
 * Keyed on tenant, agent profile hash, operation and key. The response body is sealed and holds the
 * exact bytes that were sent, so `{}` replays as `{}`.
 *
 * The key parts are stored through `StorageKey::fit()`: the operation carries the resource id the
 * request named, which has no length limit. The sealing context keeps the unshortened parts.
 */
final class DoctrineDbalIdempotencyRepository implements IdempotencyRepositoryInterface
{
    private const KEY_WHERE = 'tenant_id = :tenant AND agent_profile_hash = :agent AND operation = :operation AND idempotency_key = :idem';

    /**
     * @param int $ttlSeconds     how long a completed record is replayable
     * @param int $inFlightSeconds how long a claim blocks its key before a crashed owner's claim is released
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly SecretEncryptorInterface $secretEncryptor,
        private readonly ClockInterface $clock,
        private readonly int $ttlSeconds = 86400,
        private readonly int $inFlightSeconds = 120,
    ) {
    }

    public function claimPending(IdempotencyKey $key, string $fingerprint, ?string $tenantId = null): bool
    {
        $tenant = TenantKey::of($tenantId);
        $now = $this->clock->now()->getTimestamp();

        $this->connection->executeStatement(
            'DELETE FROM ucp_idempotency WHERE ' . self::KEY_WHERE . ' AND expires_at < :now',
            $this->keyParameters($tenant, $key) + ['now' => $now],
        );

        try {
            $this->connection->insert('ucp_idempotency', $this->keyData($tenant, $key) + [
                'fingerprint' => $fingerprint,
                'status' => IdempotencyStatus::InFlight->value,
                'replayable' => 1,
                'created_at' => $now,
                'expires_at' => $now + $this->inFlightSeconds,
            ]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    public function find(IdempotencyKey $key, ?string $tenantId = null): ?IdempotencyRecord
    {
        $tenant = TenantKey::of($tenantId);
        $row = $this->connection->fetchAssociative(
            'SELECT fingerprint, status, status_code, response_body, replayable FROM ucp_idempotency WHERE ' . self::KEY_WHERE . ' AND expires_at >= :now',
            $this->keyParameters($tenant, $key) + ['now' => $this->clock->now()->getTimestamp()],
        );
        if ($row === false) {
            return null;
        }

        return new IdempotencyRecord(
            $key,
            Row::string($row, 'fingerprint'),
            IdempotencyStatus::from(Row::string($row, 'status')),
            isset($row['status_code']) ? Row::int($row, 'status_code') : null,
            isset($row['response_body']) ? $this->secretEncryptor->decrypt(Row::string($row, 'response_body'), $this->context($tenant, $key)) : null,
            Row::int($row, 'replayable') === 1,
        );
    }

    public function save(IdempotencyRecord $record, ?string $tenantId = null): void
    {
        $tenant = TenantKey::of($tenantId);
        $now = $this->clock->now()->getTimestamp();

        Upsert::row($this->connection, 'ucp_idempotency', $this->keyData($tenant, $record->key) + [
            'fingerprint' => $record->fingerprint,
            'status' => $record->status->value,
            'status_code' => $record->statusCode,
            'response_body' => $record->responseBody !== null
                ? $this->secretEncryptor->encrypt($record->responseBody, $this->context($tenant, $record->key))
                : null,
            'replayable' => $record->replayable ? 1 : 0,
            'created_at' => $now,
            'expires_at' => $now + ($record->isInFlight() ? $this->inFlightSeconds : $this->ttlSeconds),
        ], ['tenant_id', 'agent_profile_hash', 'operation', 'idempotency_key']);
    }

    public function delete(IdempotencyKey $key, ?string $tenantId = null): void
    {
        $this->connection->executeStatement(
            'DELETE FROM ucp_idempotency WHERE ' . self::KEY_WHERE,
            $this->keyParameters(TenantKey::of($tenantId), $key),
        );
    }

    public function purgeExpired(int $olderThanUnixTimestamp): void
    {
        $this->connection->executeStatement(
            'DELETE FROM ucp_idempotency WHERE expires_at < :threshold',
            ['threshold' => $olderThanUnixTimestamp],
        );
    }

    /**
     * @return array<string, string>
     */
    private function keyParameters(string $tenant, IdempotencyKey $key): array
    {
        $data = $this->keyData($tenant, $key);

        return ['tenant' => $tenant, 'agent' => $data['agent_profile_hash'], 'operation' => $data['operation'], 'idem' => $data['idempotency_key']];
    }

    /**
     * @return array<string, string>
     */
    private function keyData(string $tenant, IdempotencyKey $key): array
    {
        return [
            'tenant_id' => $tenant,
            'agent_profile_hash' => StorageKey::fit($key->agentProfileHash, StorageSchemaDefinition::SHORT_KEY_LENGTH),
            'operation' => StorageKey::fit($key->operation, StorageSchemaDefinition::SHORT_KEY_LENGTH),
            'idempotency_key' => StorageKey::fit($key->key, StorageSchemaDefinition::IDEMPOTENCY_KEY_LENGTH),
        ];
    }

    private function context(string $tenant, IdempotencyKey $key): string
    {
        return implode("\0", [$tenant, $key->agentProfileHash, $key->operation, $key->key]);
    }
}
