<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Storage;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Ucp\Sdk\Repository\DiscoveryBudgetRepositoryInterface;

/**
 * The backoff `uri` comes from the platform and is stored through `StorageKey::fit()`.
 */
final class DoctrineDbalDiscoveryBudgetRepository implements DiscoveryBudgetRepositoryInterface
{
    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    public function countFetch(int $windowStart, ?string $tenantId = null): int
    {
        $keys = ['tenant' => TenantKey::of($tenantId), 'window' => $windowStart];
        // An atomic increment, so concurrent workers share one window count instead of each
        // reading the same value and writing it back plus one.
        $increment = 'UPDATE ucp_discovery_windows SET fetches = fetches + 1 WHERE tenant_id = :tenant AND window_start = :window';

        if ($this->connection->executeStatement($increment, $keys) === 0) {
            try {
                $this->connection->insert('ucp_discovery_windows', ['tenant_id' => $keys['tenant'], 'window_start' => $windowStart, 'fetches' => 1]);

                return 1;
            } catch (UniqueConstraintViolationException) {
                $this->connection->executeStatement($increment, $keys);
            }
        }

        return Row::toInt($this->connection->fetchOne(
            'SELECT fetches FROM ucp_discovery_windows WHERE tenant_id = :tenant AND window_start = :window',
            $keys,
        ));
    }

    public function retryAfter(string $uri, ?string $tenantId = null): ?int
    {
        $retryAfter = $this->connection->fetchOne(
            'SELECT retry_after FROM ucp_discovery_backoff WHERE tenant_id = :tenant AND uri = :uri',
            ['tenant' => TenantKey::of($tenantId), 'uri' => self::uriKey($uri)],
        );

        return $retryAfter === false ? null : Row::toInt($retryAfter);
    }

    public function recordFailure(string $uri, int $retryAfter, ?string $tenantId = null): int
    {
        $tenant = TenantKey::of($tenantId);
        $key = self::uriKey($uri);
        $increment = 'UPDATE ucp_discovery_backoff SET failures = failures + 1, retry_after = :retry_after WHERE tenant_id = :tenant AND uri = :uri';
        $parameters = ['tenant' => $tenant, 'uri' => $key, 'retry_after' => $retryAfter];

        if ($this->connection->executeStatement($increment, $parameters) === 0) {
            try {
                $this->connection->insert('ucp_discovery_backoff', ['tenant_id' => $tenant, 'uri' => $key, 'failures' => 1, 'retry_after' => $retryAfter]);

                return 1;
            } catch (UniqueConstraintViolationException) {
                $this->connection->executeStatement($increment, $parameters);
            }
        }

        return Row::toInt($this->connection->fetchOne(
            'SELECT failures FROM ucp_discovery_backoff WHERE tenant_id = :tenant AND uri = :uri',
            ['tenant' => $tenant, 'uri' => $key],
        ));
    }

    public function extendBackoff(string $uri, int $retryAfter, ?string $tenantId = null): void
    {
        $this->connection->update('ucp_discovery_backoff', ['retry_after' => $retryAfter], ['tenant_id' => TenantKey::of($tenantId), 'uri' => self::uriKey($uri)]);
    }

    public function clearFailures(string $uri, ?string $tenantId = null): void
    {
        $this->connection->delete('ucp_discovery_backoff', ['tenant_id' => TenantKey::of($tenantId), 'uri' => self::uriKey($uri)]);
    }

    public function purgeExpired(int $olderThanUnixTimestamp): void
    {
        $this->connection->executeStatement(
            'DELETE FROM ucp_discovery_windows WHERE window_start < :threshold',
            ['threshold' => $olderThanUnixTimestamp],
        );
        $this->connection->executeStatement(
            'DELETE FROM ucp_discovery_backoff WHERE retry_after < :threshold',
            ['threshold' => $olderThanUnixTimestamp],
        );
    }

    private static function uriKey(string $uri): string
    {
        return StorageKey::fit($uri, StorageSchemaDefinition::URI_LENGTH);
    }
}
