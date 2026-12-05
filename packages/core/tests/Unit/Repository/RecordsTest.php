<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Repository;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Repository\Record\CachedDocument;
use Ucp\Sdk\Repository\Record\IdempotencyKey;
use Ucp\Sdk\Repository\Record\IdempotencyRecord;
use Ucp\Sdk\Repository\Record\IdempotencyStatus;
use Ucp\Sdk\Repository\Record\SigningKeyStatus;

#[CoversClass(IdempotencyKey::class)]
#[CoversClass(IdempotencyRecord::class)]
#[CoversClass(CachedDocument::class)]
#[CoversClass(SigningKeyStatus::class)]
final class RecordsTest extends TestCase
{
    #[Test]
    public function anIdempotencyKeyNeedsAnAgentProfileHash(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new IdempotencyKey('', 'create_checkout', 'key-1');
    }

    #[Test]
    public function anIdempotencyKeyNeedsAnOperation(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new IdempotencyKey('agent', '', 'key-1');
    }

    #[Test]
    public function anIdempotencyKeyNeedsAKey(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new IdempotencyKey('agent', 'create_checkout', '');
    }

    #[Test]
    public function anIdempotencyRecordKnowsWhetherItIsStillInFlight(): void
    {
        $key = new IdempotencyKey('agent', 'create_checkout', 'key-1');

        self::assertTrue((new IdempotencyRecord($key, 'fp', IdempotencyStatus::InFlight))->isInFlight());
        self::assertFalse((new IdempotencyRecord($key, 'fp', IdempotencyStatus::Completed, 200, '{}'))->isInFlight());
    }

    #[Test]
    public function aCachedDocumentIsFreshUntilItsExpiryInclusive(): void
    {
        $document = new CachedDocument('https://p.example/ucp', '{}', 1000);

        self::assertTrue($document->isFresh(1000));
        self::assertFalse($document->isFresh(1001));
    }

    #[Test]
    public function onlyARetiredSigningKeyIsUnpublished(): void
    {
        self::assertTrue(SigningKeyStatus::Active->isPublished());
        self::assertTrue(SigningKeyStatus::Retiring->isPublished());
        self::assertFalse(SigningKeyStatus::Retired->isPublished());
    }
}
