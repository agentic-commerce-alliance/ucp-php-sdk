<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Tests\Integration\Storage;

use PHPUnit\Framework\Attributes\Test;
use Ucp\Sdk\Repository\Record\IdempotencyKey;
use Ucp\Sdk\Repository\Record\IdempotencyRecord;
use Ucp\Sdk\Repository\Record\IdempotencyStatus;
use Ucp\Sdk\Symfony\Storage\DoctrineDbalIdempotencyRepository;
use Ucp\Sdk\Symfony\Storage\Row;

final class DoctrineDbalIdempotencyRepositoryTest extends StorageTestCase
{
    private DoctrineDbalIdempotencyRepository $repository;

    private IdempotencyKey $key;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repository = new DoctrineDbalIdempotencyRepository($this->connection, $this->encryptor, $this->clock, 1000, 60);
        $this->key = new IdempotencyKey('agent-hash', 'create_checkout', 'idem-1');
    }

    #[Test]
    public function aFirstClaimWinsAndTheSecondOneLoses(): void
    {
        self::assertTrue($this->repository->claimPending($this->key, 'fp'));
        self::assertFalse($this->repository->claimPending($this->key, 'fp'));
    }

    #[Test]
    public function aClaimIsVisibleAsInFlightWithItsFingerprint(): void
    {
        $this->repository->claimPending($this->key, 'fp-1');

        $record = $this->repository->find($this->key);

        self::assertNotNull($record);
        self::assertTrue($record->isInFlight());
        self::assertSame('fp-1', $record->fingerprint);
        self::assertNull($record->responseBody);
    }

    #[Test]
    public function aCompletedRecordReplacesTheClaimAndKeepsTheExactBytes(): void
    {
        $this->repository->claimPending($this->key, 'fp');

        $this->repository->save(new IdempotencyRecord($this->key, 'fp', IdempotencyStatus::Completed, 201, '{}'));

        $record = $this->repository->find($this->key);
        self::assertNotNull($record);
        self::assertSame(IdempotencyStatus::Completed, $record->status);
        self::assertSame(201, $record->statusCode);
        self::assertSame('{}', $record->responseBody, 'an empty object must not come back as []');
        self::assertTrue($record->replayable);
    }

    #[Test]
    public function aCompletedRecordCanBeMarkedNotReplayable(): void
    {
        $this->repository->save(new IdempotencyRecord($this->key, 'fp', IdempotencyStatus::Completed, 200, null, false));

        self::assertFalse($this->repository->find($this->key)?->replayable);
    }

    #[Test]
    public function theResponseBodyIsNotStoredInPlainText(): void
    {
        $this->repository->save(new IdempotencyRecord($this->key, 'fp', IdempotencyStatus::Completed, 200, '{"secret":"value"}'));

        $stored = Row::toString($this->connection->fetchOne('SELECT response_body FROM ucp_idempotency'));

        self::assertStringNotContainsString('secret', $stored);
    }

    #[Test]
    public function aBodySwappedIntoAnotherRowFailsClosed(): void
    {
        $other = new IdempotencyKey('agent-hash', 'create_checkout', 'idem-2');
        $this->repository->save(new IdempotencyRecord($this->key, 'fp', IdempotencyStatus::Completed, 200, '{"a":1}'));
        $this->repository->save(new IdempotencyRecord($other, 'fp', IdempotencyStatus::Completed, 200, '{"b":2}'));
        $this->connection->executeStatement(
            'UPDATE ucp_idempotency SET response_body = (SELECT response_body FROM ucp_idempotency WHERE idempotency_key = :from) WHERE idempotency_key = :to',
            ['from' => 'idem-1', 'to' => 'idem-2'],
        );

        $this->expectException(\Ucp\Sdk\Symfony\Storage\SecretEncryptionException::class);

        $this->repository->find($other);
    }

    #[Test]
    public function theSameKeyUnderAnotherTenantAgentOrOperationIsAnotherRecord(): void
    {
        $this->repository->save(new IdempotencyRecord($this->key, 'fp', IdempotencyStatus::Completed, 200, '{"t":0}'));

        self::assertNull($this->repository->find($this->key, 'tenant-a'));
        self::assertNull($this->repository->find(new IdempotencyKey('other-agent', 'create_checkout', 'idem-1')));
        self::assertNull($this->repository->find(new IdempotencyKey('agent-hash', 'update_checkout', 'idem-1')));
        self::assertTrue($this->repository->claimPending($this->key, 'fp', 'tenant-a'));
    }

    #[Test]
    public function anAbandonedClaimIsReleasedOnceItsInFlightWindowEnds(): void
    {
        $this->repository->claimPending($this->key, 'fp');
        $this->now += 61;

        self::assertNull($this->repository->find($this->key), 'an expired claim is not reported');
        self::assertTrue($this->repository->claimPending($this->key, 'fp-2'), 'and can be claimed again');
        self::assertSame('fp-2', $this->repository->find($this->key)?->fingerprint);
    }

    #[Test]
    public function aCompletedRecordStopsReplayingAfterItsRetention(): void
    {
        $this->repository->save(new IdempotencyRecord($this->key, 'fp', IdempotencyStatus::Completed, 200, '{}'));

        $this->now += 999;
        self::assertNotNull($this->repository->find($this->key));
        $this->now += 2;
        self::assertNull($this->repository->find($this->key));
    }

    #[Test]
    public function deletingReleasesTheClaim(): void
    {
        $this->repository->claimPending($this->key, 'fp');

        $this->repository->delete($this->key);

        self::assertNull($this->repository->find($this->key));
        self::assertTrue($this->repository->claimPending($this->key, 'fp'));
    }

    #[Test]
    public function purgingRemovesExpiredRecordsOfEveryTenant(): void
    {
        $this->repository->save(new IdempotencyRecord($this->key, 'fp', IdempotencyStatus::Completed, 200, '{}'));
        $this->repository->save(new IdempotencyRecord($this->key, 'fp', IdempotencyStatus::Completed, 200, '{}'), 'tenant-a');

        $this->repository->purgeExpired($this->now + 1001);

        self::assertSame(0, $this->rowCount('ucp_idempotency'));
    }

    #[Test]
    public function purgingKeepsRecordsThatHaveNotExpired(): void
    {
        $this->repository->save(new IdempotencyRecord($this->key, 'fp', IdempotencyStatus::Completed, 200, '{}'));

        $this->repository->purgeExpired($this->now + 999);

        self::assertNotNull($this->repository->find($this->key));
    }

    #[Test]
    public function anOperationWithAResourceIdLongerThanItsColumnIsKeyedOnItsDigest(): void
    {
        $operation = 'complete_checkout:' . str_repeat('c', 300);
        $key = new IdempotencyKey('agent-hash', $operation, 'idem-1');

        self::assertTrue($this->repository->claimPending($key, 'fp'));
        $this->repository->save(new IdempotencyRecord($key, 'fp', IdempotencyStatus::Completed, 200, '{"id":"long"}'));

        self::assertSame('{"id":"long"}', $this->repository->find($key)?->responseBody);
        self::assertNull($this->repository->find(new IdempotencyKey('agent-hash', $operation . 'x', 'idem-1')), 'another long resource id is another key');
        self::assertSame('sha256:' . hash('sha256', $operation), $this->connection->fetchOne('SELECT operation FROM ucp_idempotency'));
    }

    #[Test]
    public function keyPartsThatFitTheirColumnsAreStoredUnchanged(): void
    {
        $key = new IdempotencyKey(str_repeat('a', 128), str_repeat('o', 128), str_repeat('k', 255));

        $this->repository->claimPending($key, 'fp');

        self::assertSame(
            ['agent_profile_hash' => str_repeat('a', 128), 'operation' => str_repeat('o', 128), 'idempotency_key' => str_repeat('k', 255)],
            $this->connection->fetchAssociative('SELECT agent_profile_hash, operation, idempotency_key FROM ucp_idempotency'),
        );
    }
}
