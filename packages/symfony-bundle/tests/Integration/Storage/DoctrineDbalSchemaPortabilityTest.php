<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Tests\Integration\Storage;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Repository\Record\CachedDocument;
use Ucp\Sdk\Repository\Record\IdempotencyKey;
use Ucp\Sdk\Repository\Record\IdempotencyRecord;
use Ucp\Sdk\Repository\Record\IdempotencyStatus;
use Ucp\Sdk\Repository\Record\OAuthStateRecord;
use Ucp\Sdk\Repository\Record\SigningKeyRecord;
use Ucp\Sdk\Service\ClockInterface;
use Ucp\Sdk\Symfony\Storage\ConnectionFactory;
use Ucp\Sdk\Symfony\Storage\DefaultSecretEncryptor;
use Ucp\Sdk\Symfony\Storage\DoctrineDbalAgentKeyDirectoryCacheRepository;
use Ucp\Sdk\Symfony\Storage\DoctrineDbalDiscoveryBudgetRepository;
use Ucp\Sdk\Symfony\Storage\DoctrineDbalIdempotencyRepository;
use Ucp\Sdk\Symfony\Storage\DoctrineDbalOAuthStateRepository;
use Ucp\Sdk\Symfony\Storage\DoctrineDbalPlatformProfileCacheRepository;
use Ucp\Sdk\Symfony\Storage\DoctrineDbalSignatureNonceRepository;
use Ucp\Sdk\Symfony\Storage\DoctrineDbalSigningKeyRepository;
use Ucp\Sdk\Symfony\Storage\IncompatibleStorageSchemaException;
use Ucp\Sdk\Symfony\Storage\SchemaBootstrapper;
use Ucp\Sdk\Symfony\Storage\StorageSchemaDefinition;

/**
 * Runs on SQLite always. MySQL, MariaDB and PostgreSQL run when their DSN variable is set
 * (UCP_STORAGE_MYSQL_DSN, UCP_STORAGE_MARIADB_DSN, UCP_STORAGE_POSTGRES_DSN); a DSN that is set but
 * unreachable fails the test. With UCP_STORAGE_REQUIRE_PLATFORMS=1 a missing DSN fails too, which
 * is how CI keeps a skipped platform from passing for a green one.
 *
 * The configured databases are wiped of the SDK's tables and of the `host_*` tables used here.
 */
final class DoctrineDbalSchemaPortabilityTest extends TestCase
{
    private const HOST_TABLES = ['host_orders'];

    private Connection $connection;

    private SchemaBootstrapper $bootstrapper;

    protected function tearDown(): void
    {
        if (isset($this->connection)) {
            $this->dropOwnedTables();
            $this->connection->close();
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function platforms(): iterable
    {
        yield 'sqlite' => ['sqlite', 'sqlite:///:memory:'];
        yield 'mysql 8.4' => ['mysql', (string) getenv('UCP_STORAGE_MYSQL_DSN')];
        yield 'mariadb 11' => ['mariadb', (string) getenv('UCP_STORAGE_MARIADB_DSN')];
        yield 'postgresql 16' => ['postgresql', (string) getenv('UCP_STORAGE_POSTGRES_DSN')];
    }

    #[Test]
    #[DataProvider('platforms')]
    public function itCreatesEveryTableAndLeavesTheSchemaUnchangedOnTheSecondRun(string $platform, string $dsn): void
    {
        $this->connect($platform, $dsn);

        $this->bootstrapper->ensureSchema();
        $afterFirstRun = $this->describeOwnedTables();
        $this->bootstrapper->ensureSchema();

        self::assertSame((new StorageSchemaDefinition())->tableNames(), array_keys($afterFirstRun));
        self::assertSame($afterFirstRun, $this->describeOwnedTables());
    }

    #[Test]
    #[DataProvider('platforms')]
    public function itKeepsAHostAddedColumnAndIndexAndTheirValuesAcrossRuns(string $platform, string $dsn): void
    {
        // #260: the bootstrapper used to diff the live schema against the SDK's and drop whatever
        // the SDK did not know about.
        $this->connect($platform, $dsn);
        $this->bootstrapper->ensureSchema();
        $this->connection->executeStatement('ALTER TABLE ucp_signing_keys ADD COLUMN host_extra VARCHAR(64) NULL');
        $this->connection->executeStatement('CREATE INDEX idx_host_extra ON ucp_signing_keys (host_extra)');
        $this->signingKeys()->save(new SigningKeyRecord('kid-1', 'public', 'private', 'ES256'));
        $this->connection->executeStatement("UPDATE ucp_signing_keys SET host_extra = 'kept' WHERE kid = 'kid-1'");

        $this->bootstrapper->ensureSchema();
        $this->bootstrapper->ensureSchema();

        $table = $this->connection->createSchemaManager()->introspectTable('ucp_signing_keys');
        self::assertTrue($table->hasColumn('host_extra'), 'the host column survives');
        self::assertTrue($table->hasIndex('idx_host_extra'), 'the host index survives');
        self::assertSame('kept', $this->connection->fetchOne("SELECT host_extra FROM ucp_signing_keys WHERE kid = 'kid-1'"));
        self::assertSame('private', $this->signingKeys()->find('kid-1')?->privateKeyPem, 'SDK data is intact');
    }

    #[Test]
    #[DataProvider('platforms')]
    public function itAddsAMissingColumnAndAMissingIndexWithoutLosingRows(string $platform, string $dsn): void
    {
        $this->connect($platform, $dsn);
        $this->bootstrapper->ensureSchema();
        $this->oauthState()->save(new OAuthStateRecord('code-1', 'client', 'subject', 'refresh-1'));
        $this->connection->executeStatement('ALTER TABLE ucp_oauth_state DROP COLUMN consumed_at');
        $this->connection->createSchemaManager()->dropIndex('idx_ucp_oauth_state_expires_at', 'ucp_oauth_state');

        $this->bootstrapper->ensureSchema();

        $table = $this->connection->createSchemaManager()->introspectTable('ucp_oauth_state');
        self::assertTrue($table->hasColumn('consumed_at'), 'the missing column is added back');
        self::assertTrue($table->hasIndex('idx_ucp_oauth_state_expires_at'), 'the missing index is added back');
        self::assertSame('refresh-1', $this->oauthState()->consume('code-1')?->refreshToken);
    }

    #[Test]
    #[DataProvider('platforms')]
    public function itNeverReadsOrChangesTablesThatAreNotTheSdks(string $platform, string $dsn): void
    {
        $this->connect($platform, $dsn);
        $this->connection->executeStatement('CREATE TABLE host_orders (id INTEGER NOT NULL PRIMARY KEY, note VARCHAR(32) NOT NULL)');
        $this->connection->executeStatement("INSERT INTO host_orders (id, note) VALUES (1, 'mine')");

        $this->bootstrapper->ensureSchema();

        self::assertSame('mine', $this->connection->fetchOne('SELECT note FROM host_orders WHERE id = 1'));
        self::assertSame(['id', 'note'], array_map(
            static fn ($column): string => $column->getName(),
            $this->connection->createSchemaManager()->introspectTable('host_orders')->getColumns(),
        ));
    }

    #[Test]
    #[DataProvider('platforms')]
    public function itStoresAndReadsBackEveryRepositoryOnThisPlatform(string $platform, string $dsn): void
    {
        $this->connect($platform, $dsn);
        $this->bootstrapper->ensureSchema();
        $clock = $this->createMock(ClockInterface::class);
        $clock->method('now')->willReturn(new \DateTimeImmutable('@1800000000'));
        $encryptor = new DefaultSecretEncryptor('portability-secret');

        $signingKeys = new DoctrineDbalSigningKeyRepository($this->connection, $encryptor);
        $signingKeys->save(new SigningKeyRecord('kid-1', 'public', 'private', 'ES256', createdAt: 1_700_000_000));
        $signingKeys->save(new SigningKeyRecord('kid-1', 'public-2', 'private-2', 'ES256'), 'tenant-a');
        self::assertSame('private', $signingKeys->find('kid-1')?->privateKeyPem);
        self::assertSame('private-2', $signingKeys->find('kid-1', 'tenant-a')?->privateKeyPem);
        self::assertSame(1_700_000_000, $signingKeys->find('kid-1')->createdAt);

        $oauth = new DoctrineDbalOAuthStateRepository($this->connection, $encryptor, $clock);
        $oauth->save(new OAuthStateRecord('code-1', 'client', 'subject', 'refresh-1'));
        self::assertSame('refresh-1', $oauth->consume('code-1')?->refreshToken);
        self::assertNull($oauth->consume('code-1'), 'a code is single use');
        // The authorization flow stores the buyer, PKCE challenge, redirect_uri and scope as JSON
        // in `subject`; none of them has a length limit, so neither may the column.
        $longSubject = json_encode(['sub' => 'buyer-1', 'redirect_uri' => 'https://agent.example/cb?' . str_repeat('x', 2000), 'scope' => str_repeat('scope ', 300)], \JSON_THROW_ON_ERROR);
        $oauth->save(new OAuthStateRecord('code-2', 'client', $longSubject));
        self::assertSame($longSubject, $oauth->consume('code-2')?->subject);

        $idempotency = new DoctrineDbalIdempotencyRepository($this->connection, $encryptor, $clock);
        $key = new IdempotencyKey('agent-hash', 'create_checkout', 'idem-1');
        self::assertTrue($idempotency->claimPending($key, 'fingerprint'));
        self::assertFalse($idempotency->claimPending($key, 'fingerprint'));
        $idempotency->save(new IdempotencyRecord($key, 'fingerprint', IdempotencyStatus::Completed, 200, '{}'));
        self::assertSame('{}', $idempotency->find($key)?->responseBody);
        self::assertNull($idempotency->find($key, 'tenant-a'), 'another tenant does not see the record');

        $nonces = new DoctrineDbalSignatureNonceRepository($this->connection, $clock);
        self::assertTrue($nonces->consume('rest', 'kid-1', 'nonce-1', new \DateTimeImmutable('+5 minutes')));
        self::assertFalse($nonces->consume('rest', 'kid-1', 'nonce-1', new \DateTimeImmutable('+5 minutes')));
        self::assertTrue($nonces->has('rest', 'kid-1', 'nonce-1'));

        $document = new CachedDocument('https://p.example/ucp', '{"ucp":{}}', 1_800_000_600, '"etag"');
        $profiles = new DoctrineDbalPlatformProfileCacheRepository($this->connection);
        $profiles->save($document);
        self::assertEquals($document, $profiles->find('https://p.example/ucp'));
        $directories = new DoctrineDbalAgentKeyDirectoryCacheRepository($this->connection);
        $directories->save($document);
        self::assertTrue($directories->delete('https://p.example/ucp'));

        $budget = new DoctrineDbalDiscoveryBudgetRepository($this->connection);
        self::assertSame(1, $budget->countFetch(1_800_000_000));
        self::assertSame(2, $budget->countFetch(1_800_000_000));
        self::assertSame(1, $budget->recordFailure('https://p.example/ucp', 1_800_000_030));
        self::assertSame(1_800_000_030, $budget->retryAfter('https://p.example/ucp'));
    }

    #[Test]
    #[DataProvider('platforms')]
    public function itStoresKeyValuesLongerThanTheirColumnsOnThisPlatform(string $platform, string $dsn): void
    {
        // #338 review: a key URI over 128 characters was "Data too long" on MySQL and MariaDB and
        // "value too long" on PostgreSQL. SQLite does not enforce the length, so only the other
        // three prove this.
        $this->connect($platform, $dsn);
        $this->bootstrapper->ensureSchema();
        $clock = $this->createMock(ClockInterface::class);
        $clock->method('now')->willReturn(new \DateTimeImmutable('@1800000000'));
        $longUri = 'https://platform.example/' . str_repeat('p', 600);

        $nonces = new DoctrineDbalSignatureNonceRepository($this->connection, $clock);
        self::assertTrue($nonces->consume($longUri, str_repeat('k', 300), str_repeat('n', 300), new \DateTimeImmutable('@1800000300')));
        self::assertFalse($nonces->consume($longUri, str_repeat('k', 300), str_repeat('n', 300), new \DateTimeImmutable('@1800000300')));

        $idempotency = new DoctrineDbalIdempotencyRepository($this->connection, new DefaultSecretEncryptor('portability-secret'), $clock);
        $key = new IdempotencyKey('agent-hash', 'complete_checkout:' . str_repeat('c', 300), 'idem-1');
        self::assertTrue($idempotency->claimPending($key, 'fingerprint'));
        self::assertFalse($idempotency->claimPending($key, 'fingerprint'));

        $profiles = new DoctrineDbalPlatformProfileCacheRepository($this->connection);
        $profiles->save(new CachedDocument($longUri, '{}', 1_800_000_600));
        self::assertSame('{}', $profiles->find($longUri)?->payload);

        $budget = new DoctrineDbalDiscoveryBudgetRepository($this->connection);
        self::assertSame(1, $budget->recordFailure($longUri, 1_800_000_030));
        self::assertSame(1_800_000_030, $budget->retryAfter($longUri));
    }

    #[Test]
    #[DataProvider('platforms')]
    public function itRefusesAZeroZeroTenPrimaryKeyBeforeRunningAnyStatement(string $platform, string $dsn): void
    {
        $this->connect($platform, $dsn);
        $this->connection->executeStatement('CREATE TABLE ucp_idempotency (idempotency_key VARCHAR(191) NOT NULL, fingerprint VARCHAR(255) NOT NULL, status VARCHAR(255) NOT NULL, response_body TEXT NULL, status_code INTEGER NULL, replayable INTEGER DEFAULT 1 NOT NULL, expires_at INTEGER NULL, PRIMARY KEY (idempotency_key))');

        try {
            $this->bootstrapper->ensureSchema();
            self::fail('a 0.0.10 primary key must fail the bootstrap');
        } catch (IncompatibleStorageSchemaException $e) {
            self::assertStringContainsString('Table ucp_idempotency has the primary key (idempotency_key)', $e->getMessage());
        }

        self::assertFalse($this->connection->createSchemaManager()->tablesExist(['ucp_signing_keys']));
    }

    private function connect(string $platform, string $dsn): void
    {
        if ($dsn === '') {
            if (getenv('UCP_STORAGE_REQUIRE_PLATFORMS') === '1') {
                self::fail(sprintf('No DSN is configured for %s, but UCP_STORAGE_REQUIRE_PLATFORMS=1 demands every platform.', $platform));
            }

            self::markTestSkipped(sprintf('No DSN is configured for %s.', $platform));
        }

        try {
            $this->connection = ConnectionFactory::create($dsn);
            $this->connection->executeQuery('SELECT 1')->fetchOne();
        } catch (\Throwable $e) {
            self::fail(sprintf('The %s database is configured but unreachable: %s', $platform, $e->getMessage()));
        }

        $this->dropOwnedTables();
        $this->bootstrapper = new SchemaBootstrapper($this->connection);
    }

    private function dropOwnedTables(): void
    {
        foreach ([...(new StorageSchemaDefinition())->tableNames(), ...self::HOST_TABLES] as $table) {
            $this->connection->executeStatement('DROP TABLE IF EXISTS ' . $table);
        }
    }

    /**
     * @return array<string, array{columns: list<string>, indexes: list<string>}>
     */
    private function describeOwnedTables(): array
    {
        $description = [];
        $manager = $this->connection->createSchemaManager();
        foreach ((new StorageSchemaDefinition())->tableNames() as $name) {
            $table = $manager->introspectTable($name);
            $columns = array_map(static fn ($column): string => $column->getName() . ':' . $column->getNotnull(), $table->getColumns());
            $indexes = array_map(static fn ($index): string => implode('+', $index->getColumns()), array_values($table->getIndexes()));
            sort($columns);
            sort($indexes);
            $description[$name] = ['columns' => $columns, 'indexes' => $indexes];
        }

        return $description;
    }

    private function signingKeys(): DoctrineDbalSigningKeyRepository
    {
        return new DoctrineDbalSigningKeyRepository($this->connection, new DefaultSecretEncryptor('portability-secret'));
    }

    private function oauthState(): DoctrineDbalOAuthStateRepository
    {
        $clock = $this->createMock(ClockInterface::class);
        $clock->method('now')->willReturn(new \DateTimeImmutable('@1800000000'));

        return new DoctrineDbalOAuthStateRepository($this->connection, new DefaultSecretEncryptor('portability-secret'), $clock);
    }
}
