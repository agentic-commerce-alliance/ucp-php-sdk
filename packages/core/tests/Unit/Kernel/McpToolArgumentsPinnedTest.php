<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Kernel;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Kernel\Operation\OperationDefinition;
use Ucp\Sdk\Kernel\Operation\OperationRegistry;
use Ucp\Sdk\Kernel\Operation\ToolDescriptorGenerator;
use Ucp\Sdk\Module\CartModule;
use Ucp\Sdk\Module\CatalogModule;
use Ucp\Sdk\Module\CheckoutModule;
use Ucp\Sdk\Module\LocationModule;
use Ucp\Sdk\Module\OrderModule;
use Ucp\Sdk\Provider\CartProviderInterface;
use Ucp\Sdk\Provider\CatalogProviderInterface;
use Ucp\Sdk\Provider\CheckoutProviderInterface;
use Ucp\Sdk\Provider\LocationProviderInterface;
use Ucp\Sdk\Provider\OrderProviderInterface;
use Ucp\Sdk\Tests\Support\WireJson;

/**
 * The generated MCP tools take exactly the arguments the published UCP MCP binding defines. The
 * pinned `mcp.openrpc.json` files are the oracle, not our own tool generator.
 */
#[CoversClass(ToolDescriptorGenerator::class)]
#[CoversClass(OperationDefinition::class)]
final class McpToolArgumentsPinnedTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function bindings(): iterable
    {
        yield '2026-04-08 shopping' => ['2026-04-08/services/shopping/mcp.openrpc.json'];
        yield '2026-08-25 shopping' => ['2026-08-25/services/shopping/mcp.openrpc.json'];
        yield '2026-08-25 common' => ['2026-08-25/services/common/mcp.openrpc.json'];
    }

    #[Test]
    #[DataProvider('bindings')]
    public function everyToolOfThePinnedBindingTakesTheSpecifiedArguments(string $binding): void
    {
        $registry = new OperationRegistry([
            new CheckoutModule($this->createMock(CheckoutProviderInterface::class)),
            new CartModule($this->createMock(CartProviderInterface::class)),
            new CatalogModule($this->createMock(CatalogProviderInterface::class)),
            new LocationModule($this->createMock(LocationProviderInterface::class)),
            new OrderModule($this->createMock(OrderProviderInterface::class)),
        ]);
        $tools = [];

        foreach ((new ToolDescriptorGenerator())->generate($registry) as $tool) {
            $tools[$tool->name] = $tool;
        }

        $methods = WireJson::at(WireJson::object((string) file_get_contents(\dirname(__DIR__, 3) . '/resources/schema/pinned/' . $binding)), 'methods');
        self::assertIsArray($methods);
        self::assertNotSame([], $methods);

        foreach ($methods as $method) {
            self::assertIsArray($method);
            $name = WireJson::at($method, 'name');
            $params = WireJson::at($method, 'params');
            self::assertIsString($name);
            self::assertIsArray($params);
            $names = [];
            $required = [];

            foreach ($params as $param) {
                self::assertIsArray($param);
                $names[] = WireJson::at($param, 'name');

                if (WireJson::has($param, 'required') && WireJson::at($param, 'required') === true) {
                    $required[] = WireJson::at($param, 'name');
                }
            }

            self::assertArrayHasKey($name, $tools, sprintf('No tool for "%s".', $name));
            self::assertSame($names, array_keys((array) WireJson::at($tools[$name]->inputSchema, 'properties')), sprintf('Arguments of "%s".', $name));
            self::assertSame($required, WireJson::at($tools[$name]->inputSchema, 'required'), sprintf('Required arguments of "%s".', $name));
        }
    }
}
