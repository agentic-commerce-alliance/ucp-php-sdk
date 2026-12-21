<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Tests\Integration\Storage;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Ucp\Sdk\Symfony\Command\StorageBootstrapCommand;
use Ucp\Sdk\Symfony\Storage\ConnectionFactory;
use Ucp\Sdk\Symfony\Storage\IncompatibleStorageSchemaException;
use Ucp\Sdk\Symfony\Storage\SchemaBootstrapper;

final class SchemaBootstrapperGuardTest extends StorageTestCase
{
    /** `ucp_idempotency` as 0.0.10 created it, keyed on the client's key alone. */
    private const IDEMPOTENCY_TABLE_0_0_10 = 'CREATE TABLE ucp_idempotency (idempotency_key VARCHAR(191) NOT NULL, fingerprint VARCHAR(255) NOT NULL, status VARCHAR(255) NOT NULL, response_body TEXT NULL, status_code INTEGER NULL, replayable INTEGER DEFAULT 1 NOT NULL, expires_at INTEGER NULL, PRIMARY KEY (idempotency_key))';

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

    #[Test]
    public function aZeroZeroTenIdempotencyTableFailsTheBootstrapBeforeAnyStatementRuns(): void
    {
        $connection = ConnectionFactory::create('sqlite:///:memory:');
        $connection->executeStatement(self::IDEMPOTENCY_TABLE_0_0_10);

        try {
            (new SchemaBootstrapper($connection))->ensureSchema();
            self::fail('a 0.0.10 primary key must fail the bootstrap');
        } catch (IncompatibleStorageSchemaException $e) {
            self::assertStringContainsString(
                'Table ucp_idempotency has the primary key (idempotency_key); this SDK version needs (tenant_id, agent_profile_hash, operation, idempotency_key).',
                $e->getMessage(),
            );
            self::assertStringContainsString('docs/upgrading-to-v1.md', $e->getMessage());
        }

        $schemaManager = $connection->createSchemaManager();
        self::assertFalse($schemaManager->tablesExist(['ucp_signing_keys']), 'no missing table may be created');
        self::assertFalse($schemaManager->introspectTable('ucp_idempotency')->hasColumn('tenant_id'), 'no missing column may be added');
    }

    #[Test]
    public function anSdkTableWithoutAPrimaryKeyFailsTheBootstrap(): void
    {
        $connection = ConnectionFactory::create('sqlite:///:memory:');
        $connection->executeStatement('CREATE TABLE ucp_discovery_windows (tenant_id VARCHAR(128) NOT NULL, window_start BIGINT NOT NULL, fetches INTEGER NOT NULL)');

        $this->expectException(IncompatibleStorageSchemaException::class);
        $this->expectExceptionMessage('Table ucp_discovery_windows has no primary key; this SDK version needs (tenant_id, window_start).');

        (new SchemaBootstrapper($connection))->ensureSchema();
    }

    #[Test]
    public function aPrimaryKeyWithTheSameColumnsInAnotherOrderAndCasePasses(): void
    {
        $connection = ConnectionFactory::create('sqlite:///:memory:');
        $connection->executeStatement('CREATE TABLE ucp_discovery_windows (TENANT_ID VARCHAR(128) NOT NULL, Window_Start BIGINT NOT NULL, fetches INTEGER NOT NULL, PRIMARY KEY (Window_Start, TENANT_ID))');

        (new SchemaBootstrapper($connection))->ensureSchema();

        self::assertTrue($connection->createSchemaManager()->tablesExist(['ucp_signing_keys']));
    }

    #[Test]
    public function theCurrentSchemaPassesTheCheckOnEveryRun(): void
    {
        (new SchemaBootstrapper($this->connection))->ensureSchema();

        self::assertSame(0, $this->rowCount('ucp_idempotency'));
    }

    #[Test]
    public function theBootstrapCommandFailsWithTheMismatchAndChangesNothing(): void
    {
        $connection = ConnectionFactory::create('sqlite:///:memory:');
        $connection->executeStatement(self::IDEMPOTENCY_TABLE_0_0_10);
        $command = new CommandTester(new StorageBootstrapCommand(new SchemaBootstrapper($connection)));

        self::assertSame(Command::FAILURE, $command->execute([]));
        self::assertStringContainsString('The UCP storage schema was not changed.', $command->getDisplay());
        self::assertStringContainsString('Table ucp_idempotency has the primary key (idempotency_key)', $command->getDisplay());
        self::assertFalse($connection->createSchemaManager()->tablesExist(['ucp_signing_keys']));
    }
}
