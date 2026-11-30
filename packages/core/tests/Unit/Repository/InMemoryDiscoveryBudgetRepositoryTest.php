<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Repository;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Internal\Repository\InMemoryDiscoveryBudgetRepository;

#[CoversClass(InMemoryDiscoveryBudgetRepository::class)]
final class InMemoryDiscoveryBudgetRepositoryTest extends TestCase
{
    private const URI = 'https://a.example/.well-known/ucp';

    #[Test]
    public function itCountsFetchesPerWindow(): void
    {
        $repository = new InMemoryDiscoveryBudgetRepository();

        self::assertSame(1, $repository->countFetch(100));
        self::assertSame(2, $repository->countFetch(100));
        self::assertSame(1, $repository->countFetch(160));
    }

    #[Test]
    public function itTracksFailuresAndBackoffPerUri(): void
    {
        $repository = new InMemoryDiscoveryBudgetRepository();

        self::assertNull($repository->retryAfter(self::URI));
        self::assertSame(1, $repository->recordFailure(self::URI, 130));
        self::assertSame(2, $repository->recordFailure(self::URI, 160));
        self::assertSame(160, $repository->retryAfter(self::URI));

        $repository->extendBackoff(self::URI, 220);
        self::assertSame(220, $repository->retryAfter(self::URI));

        $repository->clearFailures(self::URI);
        self::assertNull($repository->retryAfter(self::URI));
    }

    #[Test]
    public function extendingAUriWithoutFailuresRecordsNothing(): void
    {
        $repository = new InMemoryDiscoveryBudgetRepository();

        $repository->extendBackoff('https://unknown.example/.well-known/ucp', 220);

        self::assertNull($repository->retryAfter('https://unknown.example/.well-known/ucp'));
    }

    #[Test]
    public function tenantsHaveSeparateWindowsAndBackoffs(): void
    {
        $repository = new InMemoryDiscoveryBudgetRepository();
        $repository->countFetch(100, 'tenant-a');
        $repository->recordFailure(self::URI, 130, 'tenant-a');

        self::assertSame(1, $repository->countFetch(100, 'tenant-b'));
        self::assertSame(1, $repository->countFetch(100), 'no tenant is a tenant of its own');
        self::assertNull($repository->retryAfter(self::URI, 'tenant-b'));
        self::assertSame(130, $repository->retryAfter(self::URI, 'tenant-a'));

        $repository->clearFailures(self::URI, 'tenant-b');
        self::assertSame(130, $repository->retryAfter(self::URI, 'tenant-a'));
    }

    #[Test]
    public function itPurgesOldWindowsAndEndedBackoffsForEveryTenant(): void
    {
        $repository = new InMemoryDiscoveryBudgetRepository();
        $repository->countFetch(100);
        $repository->countFetch(200);
        $repository->countFetch(100, 'tenant-a');
        $repository->recordFailure('https://old.example/.well-known/ucp', 150);
        $repository->recordFailure('https://new.example/.well-known/ucp', 250);
        $repository->recordFailure('https://old.example/.well-known/ucp', 150, 'tenant-a');

        $repository->purgeExpired(200);

        self::assertSame(1, $repository->countFetch(100), 'the purged window starts over');
        self::assertSame(1, $repository->countFetch(100, 'tenant-a'), 'tenants are purged too');
        self::assertSame(2, $repository->countFetch(200), 'the current window is kept');
        self::assertNull($repository->retryAfter('https://old.example/.well-known/ucp'));
        self::assertNull($repository->retryAfter('https://old.example/.well-known/ucp', 'tenant-a'));
        self::assertSame(250, $repository->retryAfter('https://new.example/.well-known/ucp'));
    }
}
