<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Storage;

use Doctrine\DBAL\Connection;
use Ucp\Sdk\Repository\OAuthStateRepositoryInterface;
use Ucp\Sdk\Repository\Record\OAuthStateRecord;
use Ucp\Sdk\Service\ClockInterface;

/** Codes are stored as SHA-256 hashes and refresh tokens sealed; the plain code is never persisted. */
final class DoctrineDbalOAuthStateRepository implements OAuthStateRepositoryInterface
{
    public function __construct(
        private readonly Connection $connection,
        private readonly SecretEncryptorInterface $secretEncryptor,
        private readonly ClockInterface $clock,
        private readonly int $authorizationCodeTtlSeconds = 600,
    ) {
    }

    public function save(OAuthStateRecord $state, ?string $tenantId = null): void
    {
        $tenant = TenantKey::of($tenantId);
        $codeHash = hash('sha256', $state->code);
        $now = $this->clock->now()->getTimestamp();

        Upsert::row($this->connection, 'ucp_oauth_state', [
            'tenant_id' => $tenant,
            'code_hash' => $codeHash,
            'client_id' => $state->clientId,
            'subject' => $state->subject,
            'refresh_token' => $state->refreshToken !== null
                ? $this->secretEncryptor->encrypt($state->refreshToken, $tenant . "\0" . $codeHash)
                : null,
            'expires_at' => $state->expiresAt ?? $now + $this->authorizationCodeTtlSeconds,
            'consumed_at' => null,
            'created_at' => $now,
        ], ['tenant_id', 'code_hash']);
    }

    public function consume(string $code, ?string $tenantId = null): ?OAuthStateRecord
    {
        $tenant = TenantKey::of($tenantId);
        $codeHash = hash('sha256', $code);
        $now = $this->clock->now()->getTimestamp();

        // The single UPDATE is the claim: of two concurrent callers exactly one sees one affected row.
        $claimed = $this->connection->executeStatement(
            'UPDATE ucp_oauth_state SET consumed_at = :consumed_at WHERE tenant_id = :tenant AND code_hash = :hash AND consumed_at IS NULL AND expires_at >= :now',
            ['consumed_at' => $now, 'now' => $now, 'tenant' => $tenant, 'hash' => $codeHash],
        );
        if ($claimed !== 1) {
            return null;
        }

        $row = $this->connection->fetchAssociative(
            'SELECT client_id, subject, refresh_token, expires_at FROM ucp_oauth_state WHERE tenant_id = :tenant AND code_hash = :hash',
            ['tenant' => $tenant, 'hash' => $codeHash],
        );
        if ($row === false) {
            return null;
        }

        return new OAuthStateRecord(
            $code,
            Row::string($row, 'client_id'),
            Row::string($row, 'subject'),
            isset($row['refresh_token']) ? $this->secretEncryptor->decrypt(Row::string($row, 'refresh_token'), $tenant . "\0" . $codeHash) : null,
            Row::int($row, 'expires_at'),
        );
    }

    public function purgeExpired(int $olderThanUnixTimestamp): void
    {
        $this->connection->executeStatement(
            'DELETE FROM ucp_oauth_state WHERE expires_at < :expired OR (consumed_at IS NOT NULL AND consumed_at < :consumed)',
            ['expired' => $olderThanUnixTimestamp, 'consumed' => $olderThanUnixTimestamp],
        );
    }
}
