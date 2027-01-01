<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Storage;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\AbstractAsset;
use Doctrine\DBAL\Schema\AbstractSchemaManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Type;

/**
 * Brings the SDK's storage tables up to what this SDK version needs, and nothing more.
 *
 * It creates missing tables, adds missing columns and adds missing indexes. It never emits a
 * statement that drops or alters anything that exists: a column or index a host application added
 * to an SDK table survives every run, and a second run changes nothing. Tables that are not the
 * SDK's are never read.
 *
 * Public so a host can prepare storage during installation or an upgrade, before its request
 * container exists. Works on Doctrine DBAL 3.7+ and 4.x.
 *
 * Columns added to a table that already holds rows are added as nullable, because a NOT NULL
 * column without a value cannot be added to populated tables on every platform. Changing a primary
 * key is not additive; that is a migration the host owns. Before it runs any statement, it compares
 * the primary key of every existing SDK table with the one this version needs, ignoring order and
 * case, and throws `IncompatibleStorageSchemaException` naming each table that differs or has
 * none. A 0.0.x table therefore fails the bootstrap instead of the first request that depends on
 * the new key.
 */
final class SchemaBootstrapper
{
    private readonly StorageSchemaDefinition $schemaDefinition;

    public function __construct(
        private readonly Connection $connection,
    ) {
        $this->schemaDefinition = new StorageSchemaDefinition();
    }

    /**
     * @throws IncompatibleStorageSchemaException when an existing SDK table has another primary key
     *                                            or none; no statement has run then
     */
    public function ensureSchema(): void
    {
        $schemaManager = $this->connection->createSchemaManager();

        $this->assertPrimaryKeys($schemaManager);
        $this->execute($this->tableAndColumnStatements($schemaManager));
        $this->execute($this->indexStatements($schemaManager));
    }

    /**
     * @param AbstractSchemaManager<\Doctrine\DBAL\Platforms\AbstractPlatform> $schemaManager
     *
     * @throws IncompatibleStorageSchemaException when an existing SDK table has another primary key or none
     */
    private function assertPrimaryKeys(AbstractSchemaManager $schemaManager): void
    {
        $live = $this->introspectOwnedSchema($schemaManager);
        $desired = $this->schemaDefinition->createSchema($schemaManager->createSchemaConfig(), $live->getNamespaces());

        $mismatches = [];
        foreach ($desired->getTables() as $desiredTable) {
            $name = $this->unqualified($desiredTable->getName());
            $liveTable = $this->findTable($live, $name);
            if ($liveTable === null) {
                continue;
            }

            $liveKey = $this->primaryKeyColumns($liveTable);
            $expectedKey = $this->primaryKeyColumns($desiredTable);
            if ($this->sorted($liveKey) !== $this->sorted($expectedKey)) {
                $mismatches[$name] = ['live' => $liveKey, 'expected' => $expectedKey];
            }
        }

        if ($mismatches !== []) {
            throw IncompatibleStorageSchemaException::primaryKeys($mismatches);
        }
    }

    /**
     * @return list<string> lower-cased and unquoted, in key order
     */
    private function primaryKeyColumns(Table $table): array
    {
        return array_map(
            static fn (string $column): string => strtolower(trim($column, '`"[]')),
            $table->getPrimaryKey()?->getColumns() ?? [],
        );
    }

    /**
     * @param list<string> $columns
     *
     * @return list<string>
     */
    private function sorted(array $columns): array
    {
        sort($columns);

        return $columns;
    }

    /**
     * @param AbstractSchemaManager<\Doctrine\DBAL\Platforms\AbstractPlatform> $schemaManager
     *
     * @return list<string>
     */
    private function tableAndColumnStatements(AbstractSchemaManager $schemaManager): array
    {
        $live = $this->introspectOwnedSchema($schemaManager);
        $desired = $this->schemaDefinition->createSchema($schemaManager->createSchemaConfig(), $live->getNamespaces());

        // The target is the live table plus what is missing, not the desired table: diffing live
        // against it can contain additions only, so a host's own columns can never show up as drops.
        $liveTables = [];
        $targetTables = [];
        foreach ($desired->getTables() as $desiredTable) {
            $name = $this->unqualified($desiredTable->getName());
            $liveTable = $this->findTable($live, $name);
            if ($liveTable === null) {
                $targetTables[] = clone $desiredTable;

                continue;
            }

            $liveTables[] = clone $liveTable;
            $targetTables[] = $this->withMissingColumns($liveTable, $desiredTable);
        }

        $config = $schemaManager->createSchemaConfig();
        $diff = $schemaManager->createComparator()->compareSchemas(
            new Schema($liveTables, [], $config, $live->getNamespaces()),
            new Schema($targetTables, [], $config, $live->getNamespaces()),
        );

        return $this->connection->getDatabasePlatform()->getAlterSchemaSQL($diff);
    }

    /**
     * @param AbstractSchemaManager<\Doctrine\DBAL\Platforms\AbstractPlatform> $schemaManager
     *
     * @return list<string>
     */
    private function indexStatements(AbstractSchemaManager $schemaManager): array
    {
        $live = $this->introspectOwnedSchema($schemaManager);
        $desired = $this->schemaDefinition->createSchema($schemaManager->createSchemaConfig(), $live->getNamespaces());
        $platform = $this->connection->getDatabasePlatform();

        $statements = [];
        foreach ($desired->getTables() as $desiredTable) {
            $liveTable = $this->findTable($live, $this->unqualified($desiredTable->getName()));
            if ($liveTable === null) {
                continue;
            }

            foreach ($desiredTable->getIndexes() as $index) {
                if ($index->isPrimary() || $liveTable->hasIndex($index->getName())) {
                    continue;
                }

                $statements[] = $platform->getCreateIndexSQL($index, $liveTable->getName());
            }
        }

        return $statements;
    }

    private function withMissingColumns(Table $liveTable, Table $desiredTable): Table
    {
        $target = clone $liveTable;
        foreach ($desiredTable->getColumns() as $column) {
            if ($target->hasColumn($column->getName())) {
                continue;
            }

            $target->addColumn($column->getName(), Type::lookupName($column->getType()), [
                'length' => $column->getLength(),
                'default' => $column->getDefault(),
                'notnull' => false,
            ]);
        }

        return $target;
    }

    /**
     * @param list<string> $statements
     */
    private function execute(array $statements): void
    {
        foreach ($statements as $statement) {
            if (preg_match('/\bDROP\b/i', $statement) === 1) {
                throw new \LogicException(sprintf('Refusing to run a statement that drops something: %s', $statement));
            }
        }

        foreach ($statements as $statement) {
            $this->connection->executeStatement($statement);
        }
    }

    /**
     * Reflects only the SDK's own tables, through a temporary asset filter that is restored
     * afterwards. A plain introspection reads every table, and a foreign column type the platform
     * cannot map (MySQL `enum`, for one) would throw before the SDK's tables are reached.
     *
     * @param AbstractSchemaManager<\Doctrine\DBAL\Platforms\AbstractPlatform> $schemaManager
     */
    private function introspectOwnedSchema(AbstractSchemaManager $schemaManager): Schema
    {
        $owned = $this->schemaDefinition->tableNames();

        $configuration = $this->connection->getConfiguration();
        $previousFilter = $configuration->getSchemaAssetsFilter();
        $configuration->setSchemaAssetsFilter(
            fn (string|AbstractAsset $asset): bool => in_array(
                $this->unqualified($asset instanceof AbstractAsset ? $asset->getName() : $asset),
                $owned,
                true,
            ),
        );

        try {
            return $schemaManager->introspectSchema();
        } finally {
            $configuration->setSchemaAssetsFilter($previousFilter);
        }
    }

    private function findTable(Schema $schema, string $unqualifiedName): ?Table
    {
        foreach ($schema->getTables() as $table) {
            if ($this->unqualified($table->getName()) === $unqualifiedName) {
                return $table;
            }
        }

        return null;
    }

    private function unqualified(string $name): string
    {
        $separator = strrpos($name, '.');

        return strtolower($separator === false ? $name : substr($name, $separator + 1));
    }
}
