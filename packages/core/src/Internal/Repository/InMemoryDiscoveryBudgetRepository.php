<?php

declare(strict_types=1);

namespace Ucp\Sdk\Internal\Repository;

use Ucp\Sdk\Repository\DiscoveryBudgetRepositoryInterface;

/**
 * Per-process discovery state. Bounds a single worker; shared storage is what makes the bound
 * hold across workers, so the bundle wires its DBAL repository instead.
 *
 * @internal
 */
final class InMemoryDiscoveryBudgetRepository implements DiscoveryBudgetRepositoryInterface
{
    /** @var array<string, array<int, int>> window start => fetches, per tenant */
    private array $fetchesByWindow = [];

    /** @var array<string, array<string, array{failures: int, retryAfter: int}>> per tenant, by URI */
    private array $failuresByUri = [];

    public function countFetch(int $windowStart, ?string $tenantId = null): int
    {
        $tenant = $tenantId ?? '';
        $this->fetchesByWindow[$tenant][$windowStart] = ($this->fetchesByWindow[$tenant][$windowStart] ?? 0) + 1;

        return $this->fetchesByWindow[$tenant][$windowStart];
    }

    public function retryAfter(string $uri, ?string $tenantId = null): ?int
    {
        return $this->failuresByUri[$tenantId ?? ''][$uri]['retryAfter'] ?? null;
    }

    public function recordFailure(string $uri, int $retryAfter, ?string $tenantId = null): int
    {
        $tenant = $tenantId ?? '';
        $failures = ($this->failuresByUri[$tenant][$uri]['failures'] ?? 0) + 1;
        $this->failuresByUri[$tenant][$uri] = ['failures' => $failures, 'retryAfter' => $retryAfter];

        return $failures;
    }

    public function extendBackoff(string $uri, int $retryAfter, ?string $tenantId = null): void
    {
        $tenant = $tenantId ?? '';
        if (isset($this->failuresByUri[$tenant][$uri])) {
            $this->failuresByUri[$tenant][$uri]['retryAfter'] = $retryAfter;
        }
    }

    public function clearFailures(string $uri, ?string $tenantId = null): void
    {
        unset($this->failuresByUri[$tenantId ?? ''][$uri]);
    }

    public function purgeExpired(int $olderThanUnixTimestamp): void
    {
        foreach ($this->fetchesByWindow as $tenant => $windows) {
            foreach (array_keys($windows) as $windowStart) {
                if ($windowStart < $olderThanUnixTimestamp) {
                    unset($this->fetchesByWindow[$tenant][$windowStart]);
                }
            }
        }

        foreach ($this->failuresByUri as $tenant => $failures) {
            foreach ($failures as $uri => $entry) {
                if ($entry['retryAfter'] < $olderThanUnixTimestamp) {
                    unset($this->failuresByUri[$tenant][$uri]);
                }
            }
        }
    }
}
