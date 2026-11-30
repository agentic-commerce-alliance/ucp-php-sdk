<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Tests\Integration\Storage;

use PHPUnit\Framework\Attributes\Test;
use Ucp\Sdk\Repository\Record\CachedDocument;
use Ucp\Sdk\Repository\Record\IdempotencyKey;
use Ucp\Sdk\Repository\Record\IdempotencyRecord;
use Ucp\Sdk\Repository\Record\IdempotencyStatus;
use Ucp\Sdk\Repository\Record\NegotiationSessionRecord;
use Ucp\Sdk\Repository\Record\OAuthStateRecord;
use Ucp\Sdk\Repository\Record\SigningKeyRecord;
use Ucp\Sdk\Repository\Record\SigningKeyStatus;
use Ucp\Sdk\Symfony\Storage\DoctrineDbalAgentKeyDirectoryCacheRepository;
use Ucp\Sdk\Symfony\Storage\DoctrineDbalDiscoveryBudgetRepository;
use Ucp\Sdk\Symfony\Storage\DoctrineDbalIdempotencyRepository;
use Ucp\Sdk\Symfony\Storage\DoctrineDbalNegotiationSessionRepository;
use Ucp\Sdk\Symfony\Storage\DoctrineDbalOAuthStateRepository;
use Ucp\Sdk\Symfony\Storage\DoctrineDbalPlatformProfileCacheRepository;
use Ucp\Sdk\Symfony\Storage\DoctrineDbalSignatureNonceRepository;
use Ucp\Sdk\Symfony\Storage\DoctrineDbalSigningKeyRepository;
use Ucp\Sdk\Symfony\Storage\StorageCleanupService;
use Ucp\Sdk\Symfony\Storage\StorageRepositories;

final class StorageCleanupServiceTest extends StorageTestCase
{
    #[Test]
    public function cleanupRemovesWhatHasExpiredInEveryTableAndKeepsWhatIsLive(): void
    {
        $oauth = new DoctrineDbalOAuthStateRepository($this->connection, $this->encryptor, $this->clock);
        $idempotency = new DoctrineDbalIdempotencyRepository($this->connection, $this->encryptor, $this->clock, 100, 10);
        $sessions = new DoctrineDbalNegotiationSessionRepository($this->connection, $this->clock, 100);
        $profiles = new DoctrineDbalPlatformProfileCacheRepository($this->connection);
        $directories = new DoctrineDbalAgentKeyDirectoryCacheRepository($this->connection);
        $nonces = new DoctrineDbalSignatureNonceRepository($this->connection, $this->clock);
        $keys = new DoctrineDbalSigningKeyRepository($this->connection, $this->encryptor);
        $budget = new DoctrineDbalDiscoveryBudgetRepository($this->connection);
        $key = new IdempotencyKey('agent', 'op', 'k');

        $oauth->save(new OAuthStateRecord('old', 'c', 's', null, $this->now - 1));
        $idempotency->save(new IdempotencyRecord($key, 'fp', IdempotencyStatus::Completed, 200, '{}'));
        $sessions->save(new NegotiationSessionRecord('s', 'https://p.example', 'v', []));
        $profiles->save(new CachedDocument('p', 'b', $this->now - 1));
        $directories->save(new CachedDocument('d', 'b', $this->now - 1));
        $nonces->saveIfNew('s', 'k', 'stale', $this->now - 601);
        $nonces->saveIfNew('s', 'k', 'recent', $this->now - 599);
        $budget->countFetch($this->now - 3601);
        $budget->recordFailure('gone', $this->now - 3601);
        $budget->recordFailure('kept', $this->now - 3400);
        $keys->save(new SigningKeyRecord('retired-long-ago', 'P', 'S', 'ES256', status: SigningKeyStatus::Retired, retireAt: $this->now - 31 * 86400));
        $keys->save(new SigningKeyRecord('retired-lately', 'P', 'S', 'ES256', status: SigningKeyStatus::Retired, retireAt: $this->now - 29 * 86400));

        $this->now += 101;
        $nonces->saveIfNew('s', 'k', 'recent-2', $this->now);
        (new StorageCleanupService(new StorageRepositories($oauth, $idempotency, $sessions, $profiles, $directories, $nonces, $keys, $budget), $this->clock))->cleanup();

        foreach (['ucp_oauth_state', 'ucp_idempotency', 'ucp_negotiation_sessions', 'ucp_platform_profile_cache', 'ucp_agent_key_directory_cache'] as $table) {
            self::assertSame(0, $this->rowCount($table), $table);
        }
        self::assertFalse($nonces->has('s', 'k', 'stale'));
        self::assertTrue($nonces->has('s', 'k', 'recent-2'));
        self::assertNull($budget->retryAfter('gone'));
        self::assertNotNull($budget->retryAfter('kept'));
        self::assertSame(0, $this->rowCount('ucp_discovery_windows'));
        self::assertEquals(['retired-lately'], array_map(static fn (SigningKeyRecord $k): string => $k->kid, $keys->all()));
    }
}
