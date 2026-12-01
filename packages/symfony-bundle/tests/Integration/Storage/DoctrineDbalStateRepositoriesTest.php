<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Tests\Integration\Storage;

use PHPUnit\Framework\Attributes\Test;
use Ucp\Sdk\Repository\Record\CachedDocument;
use Ucp\Sdk\Repository\Record\NegotiationSessionRecord;
use Ucp\Sdk\Symfony\Storage\DoctrineDbalAgentKeyDirectoryCacheRepository;
use Ucp\Sdk\Symfony\Storage\DoctrineDbalDiscoveryBudgetRepository;
use Ucp\Sdk\Symfony\Storage\DoctrineDbalNegotiationSessionRepository;
use Ucp\Sdk\Symfony\Storage\DoctrineDbalPlatformProfileCacheRepository;
use Ucp\Sdk\Symfony\Storage\DoctrineDbalSignatureNonceRepository;

final class DoctrineDbalStateRepositoriesTest extends StorageTestCase
{
    #[Test]
    public function aNonceIsNewOnlyTheFirstTime(): void
    {
        $nonces = new DoctrineDbalSignatureNonceRepository($this->connection, $this->clock);
        $expiresAt = new \DateTimeImmutable('@' . ($this->now + 300));

        self::assertFalse($nonces->has('scope', 'kid', 'n-1'));
        self::assertTrue($nonces->consume('scope', 'kid', 'n-1', $expiresAt));
        self::assertFalse($nonces->consume('scope', 'kid', 'n-1', $expiresAt));
        self::assertTrue($nonces->has('scope', 'kid', 'n-1'));
    }

    #[Test]
    public function aNonceIsScopedByScopeKidAndTenant(): void
    {
        $nonces = new DoctrineDbalSignatureNonceRepository($this->connection, $this->clock);
        $expiresAt = new \DateTimeImmutable('@' . ($this->now + 300));
        $nonces->consume('scope', 'kid', 'n-1', $expiresAt);

        self::assertFalse($nonces->has('other', 'kid', 'n-1'));
        self::assertFalse($nonces->has('scope', 'other', 'n-1'));
        self::assertFalse($nonces->has('scope', 'kid', 'n-1', 'tenant-a'));
        self::assertTrue($nonces->consume('scope', 'kid', 'n-1', $expiresAt, 'tenant-a'));
    }

    #[Test]
    public function aNonceIsStoredWithWhenItWasSeenAndWhenItExpires(): void
    {
        $nonces = new DoctrineDbalSignatureNonceRepository($this->connection, $this->clock);
        $nonces->consume('scope', 'kid', 'n-1', new \DateTimeImmutable('@' . ($this->now + 360)));

        // Loose comparison: some drivers return integer columns as strings.
        self::assertEquals(
            ['created_at' => $this->now, 'expires_at' => $this->now + 360],
            $this->connection->fetchAssociative('SELECT created_at, expires_at FROM ucp_signature_nonces'),
        );
    }

    #[Test]
    public function aNonceIsPurgedOnceItsExpiryHasPassed(): void
    {
        $nonces = new DoctrineDbalSignatureNonceRepository($this->connection, $this->clock);
        $nonces->consume('s', 'k', 'expired', new \DateTimeImmutable('@' . ($this->now + 99)));
        $nonces->consume('s', 'k', 'live', new \DateTimeImmutable('@' . ($this->now + 100)));

        $nonces->purgeExpired($this->now + 100);

        self::assertFalse($nonces->has('s', 'k', 'expired'));
        self::assertTrue($nonces->has('s', 'k', 'live'));
    }

    #[Test]
    public function aRowWrittenWithoutAnExpiryIsPurgedTenMinutesAfterItWasSeen(): void
    {
        $nonces = new DoctrineDbalSignatureNonceRepository($this->connection, $this->clock);
        $this->connection->insert('ucp_signature_nonces', ['tenant_id' => '', 'scope' => 's', 'kid' => 'k', 'signature_hash' => 'old', 'created_at' => $this->now - 601]);
        $this->connection->insert('ucp_signature_nonces', ['tenant_id' => '', 'scope' => 's', 'kid' => 'k', 'signature_hash' => 'recent', 'created_at' => $this->now - 599]);

        $nonces->purgeExpired($this->now);

        self::assertFalse($nonces->has('s', 'k', 'old'));
        self::assertTrue($nonces->has('s', 'k', 'recent'));
    }

    #[Test]
    public function aNegotiationSessionRoundTripsAndIsFoundByProfileUri(): void
    {
        $sessions = new DoctrineDbalNegotiationSessionRepository($this->connection, $this->clock, 1000);
        $sessions->save(new NegotiationSessionRecord('s-1', 'https://p.example/ucp', '2026-08-25', ['dev.ucp.shopping.checkout'], ['h1', 'h2']));

        $byId = $sessions->find('s-1');
        $byUri = $sessions->findByProfileUri('https://p.example/ucp');

        self::assertNotNull($byId);
        self::assertSame('2026-08-25', $byId->protocolVersion);
        self::assertSame(['dev.ucp.shopping.checkout'], $byId->activeCapabilities);
        self::assertSame(['h1', 'h2'], $byId->paymentHandlerIds);
        self::assertSame('s-1', $byUri?->id);
        self::assertNull($sessions->find('s-1', 'tenant-a'));
        self::assertNull($sessions->findByProfileUri('https://p.example/ucp', 'tenant-a'));
    }

    #[Test]
    public function aNegotiationSessionExpiresAfterItsTtlAndIsPurged(): void
    {
        $sessions = new DoctrineDbalNegotiationSessionRepository($this->connection, $this->clock, 1000);
        $sessions->save(new NegotiationSessionRecord('s-1', 'https://p.example/ucp', 'v', []));

        $this->now += 999;
        self::assertNotNull($sessions->find('s-1'));
        $this->now += 2;
        self::assertNull($sessions->find('s-1'));
        self::assertNull($sessions->findByProfileUri('https://p.example/ucp'));

        $sessions->purgeExpired($this->now);
        self::assertSame(0, $this->rowCount('ucp_negotiation_sessions'));
    }

    #[Test]
    public function aProfileCacheStoresRawBytesPerTenantAndUri(): void
    {
        $cache = new DoctrineDbalPlatformProfileCacheRepository($this->connection);
        $cache->save(new CachedDocument('https://p.example/ucp', '{}', $this->now + 10));

        self::assertSame('{}', $cache->find('https://p.example/ucp')?->payload);
        self::assertSame($this->now + 10, $cache->find('https://p.example/ucp')->expiresAt);
        self::assertNull($cache->find('https://p.example/ucp', 'tenant-a'));
        self::assertTrue($cache->delete('https://p.example/ucp'));
        self::assertFalse($cache->delete('https://p.example/ucp'));
    }

    #[Test]
    public function aStaleDocumentIsStillReturnedSoTheCallerCanDecideAndPurgeRemovesIt(): void
    {
        $cache = new DoctrineDbalAgentKeyDirectoryCacheRepository($this->connection);
        $cache->save(new CachedDocument('https://a.example/keys', '{"keys":[]}', 100));

        self::assertFalse($cache->find('https://a.example/keys')?->isFresh(101));

        $cache->purgeExpired(101);
        self::assertNull($cache->find('https://a.example/keys'));
    }

    #[Test]
    public function aBoundedCacheEvictsTheEntriesThatExpireFirstAndKeepsTheOneJustWritten(): void
    {
        $cache = new DoctrineDbalPlatformProfileCacheRepository($this->connection, 2);
        $cache->save(new CachedDocument('u1', 'b1', 300));
        $cache->save(new CachedDocument('u2', 'b2', 200));
        $cache->save(new CachedDocument('u3', 'b3', 100));

        self::assertNotNull($cache->find('u3'), 'the entry just written stays even when it expires first');
        self::assertNotNull($cache->find('u1'));
        self::assertNull($cache->find('u2'));
    }

    #[Test]
    public function aBoundedCacheCountsPerTenant(): void
    {
        $cache = new DoctrineDbalPlatformProfileCacheRepository($this->connection, 1);
        $cache->save(new CachedDocument('u1', 'b', 100));
        $cache->save(new CachedDocument('u1', 'b', 100), 'tenant-a');

        self::assertNotNull($cache->find('u1'));
        self::assertNotNull($cache->find('u1', 'tenant-a'));
    }

    #[Test]
    public function discoveryFetchesAreCountedPerWindowAndTenant(): void
    {
        $budget = new DoctrineDbalDiscoveryBudgetRepository($this->connection);

        self::assertSame(1, $budget->countFetch(1000));
        self::assertSame(2, $budget->countFetch(1000));
        self::assertSame(1, $budget->countFetch(1060));
        self::assertSame(1, $budget->countFetch(1000, 'tenant-a'));
    }

    #[Test]
    public function failuresCountUpAndTheBackoffIsReadAndCleared(): void
    {
        $budget = new DoctrineDbalDiscoveryBudgetRepository($this->connection);

        self::assertNull($budget->retryAfter('https://p.example'));
        self::assertSame(1, $budget->recordFailure('https://p.example', 500));
        self::assertSame(2, $budget->recordFailure('https://p.example', 700));
        self::assertSame(700, $budget->retryAfter('https://p.example'));
        self::assertNull($budget->retryAfter('https://p.example', 'tenant-a'));

        $budget->clearFailures('https://p.example');

        self::assertNull($budget->retryAfter('https://p.example'));
        self::assertSame(1, $budget->recordFailure('https://p.example', 900));
    }

    #[Test]
    public function extendingABackoffMovesItsDeadlineWithoutTouchingTheFailureCount(): void
    {
        $budget = new DoctrineDbalDiscoveryBudgetRepository($this->connection);
        $budget->recordFailure('u', 500);

        $budget->extendBackoff('u', 800);

        self::assertSame(800, $budget->retryAfter('u'));
        self::assertSame(2, $budget->recordFailure('u', 900));
        self::assertNull($budget->retryAfter('u', 'tenant-a'));
    }

    #[Test]
    public function purgingDropsOldWindowsAndElapsedBackoffs(): void
    {
        $budget = new DoctrineDbalDiscoveryBudgetRepository($this->connection);
        $budget->countFetch(100);
        $budget->countFetch(500);
        $budget->recordFailure('old', 100);
        $budget->recordFailure('new', 500);

        $budget->purgeExpired(300);

        self::assertSame(1, $this->rowCount('ucp_discovery_windows'));
        self::assertNull($budget->retryAfter('old'));
        self::assertSame(500, $budget->retryAfter('new'));
    }
}
