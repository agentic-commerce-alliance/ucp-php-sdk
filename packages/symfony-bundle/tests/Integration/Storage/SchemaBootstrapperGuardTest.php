<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Tests\Integration\Storage;

use PHPUnit\Framework\Attributes\Test;
use Ucp\Sdk\Symfony\Storage\ConnectionFactory;
use Ucp\Sdk\Symfony\Storage\SchemaBootstrapper;

final class SchemaBootstrapperGuardTest extends StorageTestCase
{
    #[Test]
    public function aStatementThatDropsSomethingIsRefusedBeforeAnyStatementRuns(): void
    {
        $execute = new \ReflectionMethod(SchemaBootstrapper::class, 'execute');

        try {
            $execute->invoke(new SchemaBootstrapper($this->connection), ['CREATE TABLE guard_probe (id INT)', 'ALTER TABLE ucp_idempotency DROP COLUMN fingerprint']);
            self::fail('a dropping statement must be refused');
        } catch (\LogicException $e) {
            self::assertStringContainsString('drops something', $e->getMessage());
        }

        self::assertFalse($this->connection->createSchemaManager()->tablesExist(['guard_probe']), 'nothing may run when one statement is refused');
    }

    #[Test]
    public function statementsWithoutADropRun(): void
    {
        $execute = new \ReflectionMethod(SchemaBootstrapper::class, 'execute');

        $execute->invoke(new SchemaBootstrapper($this->connection), ['CREATE TABLE guard_probe (id INT)']);

        self::assertTrue($this->connection->createSchemaManager()->tablesExist(['guard_probe']));
    }

    #[Test]
    public function aTableTheSdkDoesNotOwnIsLeftAlone(): void
    {
        $this->connection->executeStatement('CREATE TABLE host_orders (id INT PRIMARY KEY, note TEXT)');
        $this->connection->executeStatement("INSERT INTO host_orders VALUES (1, 'kept')");

        (new SchemaBootstrapper($this->connection))->ensureSchema();

        self::assertSame('kept', $this->connection->fetchOne('SELECT note FROM host_orders'));
    }

    #[Test]
    public function theConnectionFactoryBuildsEveryAdvertisedDriverFromADsn(): void
    {
        self::assertInstanceOf(\Doctrine\DBAL\Platforms\SQLitePlatform::class, ConnectionFactory::create('sqlite:///:memory:')->getDatabasePlatform());

        foreach (['mysql://u:p@h/db' => 'pdo_mysql', 'mariadb://u:p@h/db' => 'pdo_mysql', 'postgres://u:p@h/db' => 'pdo_pgsql', 'postgresql://u:p@h/db' => 'pdo_pgsql'] as $dsn => $driver) {
            self::assertSame($driver, ConnectionFactory::create($dsn)->getParams()['driver'] ?? null, $dsn);
        }
    }
}
