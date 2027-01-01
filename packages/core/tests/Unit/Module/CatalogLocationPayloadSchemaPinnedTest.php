<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Module;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Kernel\Operation\OperationDefinition;
use Ucp\Sdk\Module\AskModule;
use Ucp\Sdk\Module\CatalogModule;
use Ucp\Sdk\Module\LocationModule;
use Ucp\Sdk\Provider\AskProviderInterface;
use Ucp\Sdk\Provider\CatalogProviderInterface;
use Ucp\Sdk\Provider\LocationProviderInterface;
use Ucp\Sdk\Tests\Support\WireJson;

/**
 * The MCP payload schema of every catalog, location and ask operation states only what the request
 * schema says, which the pinned `mcp.openrpc.json` references for the tool argument. The pinned
 * spec is the oracle, not a copy of our own arrays.
 *
 * Every node states the spec's `type`, `minItems` and `minimum`, and `items` wherever the spec has
 * them. A node that lists `properties` lists all of the spec's, with the same `required` list. A
 * node may stop at `type`: an `object` hint such as `context` does not repeat the referenced schema.
 */
#[CoversClass(CatalogModule::class)]
#[CoversClass(LocationModule::class)]
#[CoversClass(AskModule::class)]
final class CatalogLocationPayloadSchemaPinnedTest extends TestCase
{
    private const PINNED = __DIR__ . '/../../../resources/schema/pinned/';

    private const SHOPPING_0408 = '2026-04-08/services/shopping/mcp.openrpc.json';

    private const SHOPPING_0825 = '2026-08-25/services/shopping/mcp.openrpc.json';

    private const COMMON_0825 = '2026-08-25/services/common/mcp.openrpc.json';

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function tools(): iterable
    {
        yield '2026-04-08 search_catalog' => [self::SHOPPING_0408, CatalogModule::SEARCH];
        yield '2026-04-08 lookup_catalog' => [self::SHOPPING_0408, CatalogModule::LOOKUP];
        yield '2026-04-08 get_product' => [self::SHOPPING_0408, CatalogModule::GET_PRODUCT];
        yield '2026-08-25 search_catalog' => [self::SHOPPING_0825, CatalogModule::SEARCH];
        yield '2026-08-25 lookup_catalog' => [self::SHOPPING_0825, CatalogModule::LOOKUP];
        yield '2026-08-25 get_product' => [self::SHOPPING_0825, CatalogModule::GET_PRODUCT];
        yield '2026-08-25 search_locations' => [self::COMMON_0825, LocationModule::SEARCH];
        yield '2026-08-25 lookup_locations' => [self::COMMON_0825, LocationModule::LOOKUP];
        yield '2026-08-25 ask_business' => [self::COMMON_0825, AskModule::ASK];
    }

    #[Test]
    public function theOperationConstantsNameExactlyTheOperationsTheModulesDefine(): void
    {
        self::assertSame(['search_catalog', 'lookup_catalog', 'get_product'], CatalogModule::OPERATIONS);
        self::assertSame(CatalogModule::OPERATIONS, array_column((new CatalogModule($this->createMock(CatalogProviderInterface::class)))->operations(), 'name'));
        self::assertSame(['search_locations', 'lookup_locations'], LocationModule::OPERATIONS);
        self::assertSame(LocationModule::OPERATIONS, array_column((new LocationModule($this->createMock(LocationProviderInterface::class)))->operations(), 'name'));
    }

    #[Test]
    #[DataProvider('tools')]
    public function theToolArgumentAgreesWithTheRequestSchemaTheBindingReferences(string $binding, string $operation): void
    {
        $definitions = [
            ...(new CatalogModule($this->createMock(CatalogProviderInterface::class)))->operations(),
            ...(new LocationModule($this->createMock(LocationProviderInterface::class)))->operations(),
            ...(new AskModule($this->createMock(AskProviderInterface::class)))->operations(),
        ];
        $definition = array_values(array_filter($definitions, static fn (OperationDefinition $d): bool => $d->name === $operation))[0];
        $file = self::PINNED . $binding;
        $methods = WireJson::at(WireJson::object((string) file_get_contents($file)), 'methods');
        self::assertIsArray($methods);
        $method = array_values(array_filter($methods, static fn (mixed $m): bool => \is_array($m) && WireJson::at($m, 'name') === $operation));
        self::assertCount(1, $method, sprintf('The binding has no method "%s".', $operation));
        $params = WireJson::at($method[0], 'params');
        self::assertIsArray($params);
        $param = array_values(array_filter($params, static fn (mixed $p): bool => \is_array($p) && WireJson::at($p, 'name') === $definition->toolArgument));
        self::assertCount(1, $param, sprintf('"%s" takes no argument "%s".', $operation, $definition->toolArgument));
        $schema = WireJson::at($param[0], 'schema');
        self::assertIsArray($schema);

        self::assertArrayHasKey('properties', $definition->payloadSchema);
        self::assertAgrees($definition->payloadSchema, $schema, $file, $operation);
    }

    /**
     * @param array<array-key, mixed> $ours
     * @param array<array-key, mixed> $spec
     */
    private static function assertAgrees(array $ours, array $spec, string $file, string $path): void
    {
        [$spec, $file] = self::resolve($spec, $file);

        foreach (['type', 'minItems', 'minimum'] as $keyword) {
            self::assertSame($spec[$keyword] ?? null, $ours[$keyword] ?? null, sprintf('%s: %s', $path, $keyword));
        }

        if (isset($ours['properties'])) {
            $properties = $ours['properties'];
            $specProperties = $spec['properties'] ?? [];
            self::assertIsArray($properties);
            self::assertIsArray($specProperties);
            self::assertEqualsCanonicalizing(array_keys($specProperties), array_keys($properties), sprintf('%s: properties', $path));
            self::assertEqualsCanonicalizing($spec['required'] ?? [], $ours['required'] ?? [], sprintf('%s: required', $path));

            foreach ($properties as $name => $property) {
                self::assertIsArray($property);
                self::assertIsArray($specProperties[$name]);
                self::assertAgrees($property, $specProperties[$name], $file, $path . '/' . $name);
            }
        }

        if (isset($ours['items']) || isset($spec['items'])) {
            self::assertIsArray($ours['items'] ?? null, sprintf('%s: items', $path));
            self::assertIsArray($spec['items'] ?? null, sprintf('%s: items', $path));
            self::assertAgrees($ours['items'], $spec['items'], $file, $path . '/items');
        }
    }

    /**
     * Follows `$ref`s, relative to the file that holds them, until the node has none.
     *
     * @param array<array-key, mixed> $node
     *
     * @return array{array<array-key, mixed>, string}
     */
    private static function resolve(array $node, string $file): array
    {
        while (isset($node['$ref'])) {
            self::assertIsString($node['$ref']);
            [$target, $fragment] = explode('#', $node['$ref'], 2) + [1 => ''];
            $file = $target === '' ? $file : \dirname($file) . '/' . $target;
            $node = WireJson::object((string) file_get_contents($file));

            foreach ($fragment === '' ? [] : explode('/', ltrim($fragment, '/')) as $segment) {
                $node = $node[$segment] ?? null;
                self::assertIsArray($node, sprintf('Unresolvable reference into %s.', $file));
            }
        }

        return [$node, $file];
    }
}
