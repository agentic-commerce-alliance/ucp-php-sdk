<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Tests\Unit\Storage;

use Doctrine\DBAL\Schema\SchemaConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Symfony\Storage\StorageSchemaDefinition;
use Ucp\Sdk\Symfony\Storage\TenantKey;

#[CoversClass(StorageSchemaDefinition::class)]
#[CoversClass(TenantKey::class)]
final class StorageSchemaDefinitionTest extends TestCase
{
    #[Test]
    public function everyTableKeysOnTheTenantFirst(): void
    {
        $schema = (new StorageSchemaDefinition())->createSchema(new SchemaConfig());

        foreach ($schema->getTables() as $table) {
            $primaryKey = $table->getPrimaryKey();
            self::assertNotNull($primaryKey, $table->getName());
            self::assertSame('tenant_id', $primaryKey->getColumns()[0], $table->getName());
        }
    }

    #[Test]
    public function theIdempotencyKeyIsTenantProfileOperationAndKey(): void
    {
        $table = (new StorageSchemaDefinition())->createSchema(new SchemaConfig())->getTable('ucp_idempotency');

        self::assertSame(
            ['tenant_id', 'agent_profile_hash', 'operation', 'idempotency_key'],
            $table->getPrimaryKey()?->getColumns(),
        );
    }

    #[Test]
    public function noCompositeKeyExceedsTheInnoDbLimitAtFourBytesPerCharacter(): void
    {
        $schema = (new StorageSchemaDefinition())->createSchema(new SchemaConfig());

        foreach ($schema->getTables() as $table) {
            foreach ($table->getIndexes() as $index) {
                $bytes = 0;
                foreach ($index->getColumns() as $name) {
                    $column = $table->getColumn($name);
                    $bytes += 4 * ($column->getLength() ?? 0) + ($column->getLength() === null ? 8 : 0);
                }

                self::assertLessThanOrEqual(3072, $bytes, $table->getName() . ' ' . $index->getName());
            }
        }
    }

    #[Test]
    public function itListsItsOwnTableNames(): void
    {
        self::assertSame([
            'ucp_signing_keys',
            'ucp_idempotency',
            'ucp_oauth_state',
            'ucp_platform_profile_cache',
            'ucp_agent_key_directory_cache',
            'ucp_negotiation_sessions',
            'ucp_signature_nonces',
            'ucp_discovery_windows',
            'ucp_discovery_backoff',
        ], (new StorageSchemaDefinition())->tableNames());
    }

    #[Test]
    public function aMissingTenantIsStoredAsTheEmptyString(): void
    {
        self::assertSame('', TenantKey::of(null));
        self::assertSame('shop-1', TenantKey::of('shop-1'));
    }

    #[Test]
    public function aTenantIdLongerThanTheKeyColumnIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        TenantKey::of(str_repeat('t', TenantKey::MAX_LENGTH + 1));
    }
}
