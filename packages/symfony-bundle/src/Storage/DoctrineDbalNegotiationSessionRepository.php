<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Storage;

use Doctrine\DBAL\Connection;
use Ucp\Sdk\Repository\NegotiationSessionRepositoryInterface;
use Ucp\Sdk\Repository\Record\NegotiationSessionRecord;
use Ucp\Sdk\Service\ClockInterface;

final class DoctrineDbalNegotiationSessionRepository implements NegotiationSessionRepositoryInterface
{
    private const COLUMNS = 'id, platform_profile_uri, protocol_version, active_capabilities, payment_handler_ids, last_used_at';

    public function __construct(
        private readonly Connection $connection,
        private readonly ClockInterface $clock,
        private readonly int $ttlSeconds = 604800,
    ) {
    }

    public function save(NegotiationSessionRecord $session, ?string $tenantId = null): void
    {
        $now = $this->clock->now()->getTimestamp();

        Upsert::row($this->connection, 'ucp_negotiation_sessions', [
            'tenant_id' => TenantKey::of($tenantId),
            'id' => $session->id,
            'platform_profile_uri' => $session->platformProfileUri,
            'protocol_version' => $session->protocolVersion,
            'active_capabilities' => json_encode($session->activeCapabilities, JSON_THROW_ON_ERROR),
            'payment_handler_ids' => json_encode($session->paymentHandlerIds, JSON_THROW_ON_ERROR),
            'last_used_at' => $session->lastUsedAt ?? $now,
            'expires_at' => $now + $this->ttlSeconds,
        ], ['tenant_id', 'id']);
    }

    public function find(string $id, ?string $tenantId = null): ?NegotiationSessionRecord
    {
        $row = $this->connection->fetchAssociative(
            'SELECT ' . self::COLUMNS . ' FROM ucp_negotiation_sessions WHERE tenant_id = :tenant AND id = :id AND (expires_at IS NULL OR expires_at >= :now)',
            ['tenant' => TenantKey::of($tenantId), 'id' => $id, 'now' => $this->clock->now()->getTimestamp()],
        );

        return $row === false ? null : $this->hydrate($row);
    }

    public function findByProfileUri(string $platformProfileUri, ?string $tenantId = null): ?NegotiationSessionRecord
    {
        $row = $this->connection->fetchAssociative(
            'SELECT ' . self::COLUMNS . ' FROM ucp_negotiation_sessions WHERE tenant_id = :tenant AND platform_profile_uri = :uri AND (expires_at IS NULL OR expires_at >= :now) ORDER BY id ASC LIMIT 1',
            ['tenant' => TenantKey::of($tenantId), 'uri' => $platformProfileUri, 'now' => $this->clock->now()->getTimestamp()],
        );

        return $row === false ? null : $this->hydrate($row);
    }

    public function purgeExpired(int $olderThanUnixTimestamp): void
    {
        $this->connection->executeStatement(
            'DELETE FROM ucp_negotiation_sessions WHERE expires_at IS NOT NULL AND expires_at < :threshold',
            ['threshold' => $olderThanUnixTimestamp],
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): NegotiationSessionRecord
    {
        return new NegotiationSessionRecord(
            Row::string($row, 'id'),
            Row::string($row, 'platform_profile_uri'),
            Row::string($row, 'protocol_version'),
            $this->decodeList($row['active_capabilities']),
            $this->decodeList($row['payment_handler_ids'] ?? null),
            isset($row['last_used_at']) ? Row::int($row, 'last_used_at') : null,
        );
    }

    /**
     * @return list<string>
     */
    private function decodeList(mixed $json): array
    {
        if (! is_string($json)) {
            return [];
        }

        $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

        return is_array($decoded) ? array_values(array_map(static fn (mixed $value): string => Row::toString($value), $decoded)) : [];
    }
}
