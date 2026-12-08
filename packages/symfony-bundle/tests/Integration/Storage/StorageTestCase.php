<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Tests\Integration\Storage;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Service\ClockInterface;
use Ucp\Sdk\Symfony\Storage\ConnectionFactory;
use Ucp\Sdk\Symfony\Storage\DefaultSecretEncryptor;
use Ucp\Sdk\Symfony\Storage\Row;
use Ucp\Sdk\Symfony\Storage\SchemaBootstrapper;

/**
 * An in-memory SQLite database with the SDK schema, a secret encryptor and a clock the test moves
 * by setting `$now`.
 */
abstract class StorageTestCase extends TestCase
{
    protected Connection $connection;

    protected DefaultSecretEncryptor $encryptor;

    protected ClockInterface $clock;

    protected int $now = 1_800_000_000;

    protected function setUp(): void
    {
        $this->connection = ConnectionFactory::create('sqlite:///:memory:');
        (new SchemaBootstrapper($this->connection))->ensureSchema();
        $this->encryptor = new DefaultSecretEncryptor('test-secret');
        $this->clock = $this->createMock(ClockInterface::class);
        $this->clock->method('now')->willReturnCallback(fn (): \DateTimeImmutable => new \DateTimeImmutable('@' . $this->now));
    }

    protected function rowCount(string $table): int
    {
        return Row::toInt($this->connection->fetchOne('SELECT COUNT(*) FROM ' . $table));
    }
}
