<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Internal;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Internal\Uuid7;

#[CoversClass(Uuid7::class)]
final class Uuid7Test extends TestCase
{
    #[Test]
    public function itEncodesTheMillisecondTimestampVersionAndVariantOfRfc9562(): void
    {
        $uuid = Uuid7::generate(new \DateTimeImmutable('2026-01-15T12:00:00.123Z'));

        self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $uuid);
        self::assertSame(
            (int) (new \DateTimeImmutable('2026-01-15T12:00:00.123Z'))->format('Uv'),
            (int) hexdec(substr(str_replace('-', '', $uuid), 0, 12)),
        );
    }

    #[Test]
    public function twoIdsFromTheSameInstantDiffer(): void
    {
        $now = new \DateTimeImmutable();

        self::assertNotSame(Uuid7::generate($now), Uuid7::generate($now));
    }

    #[Test]
    public function idsGeneratedLaterSortAfterEarlierOnes(): void
    {
        self::assertLessThan(
            Uuid7::generate(new \DateTimeImmutable('2026-01-15T12:00:01Z')),
            Uuid7::generate(new \DateTimeImmutable('2026-01-15T12:00:00Z')),
        );
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function candidates(): iterable
    {
        yield 'lowercase uuid' => ['0190a1b2-c3d4-7e5f-8a6b-7c8d9e0f1a2b', true];
        yield 'uppercase uuid' => ['0190A1B2-C3D4-7E5F-8A6B-7C8D9E0F1A2B', true];
        yield 'msg prefixed' => ['msg_0190a1b2-c3d4-7e5f-8a6b-7c8d9e0f1a2b', false];
        yield 'too short' => ['0190a1b2-c3d4-7e5f-8a6b', false];
        yield 'trailing newline' => ["0190a1b2-c3d4-7e5f-8a6b-7c8d9e0f1a2b\n", false];
    }

    #[Test]
    #[DataProvider('candidates')]
    public function itRecognisesTheUuidTextFormat(string $candidate, bool $valid): void
    {
        self::assertSame($valid, Uuid7::isValid($candidate));
    }
}
