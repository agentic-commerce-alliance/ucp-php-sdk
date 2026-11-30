<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Kernel;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Kernel\Operation\CapabilityModuleInterface;
use Ucp\Sdk\Kernel\Operation\OperationCall;
use Ucp\Sdk\Kernel\Operation\OperationDefinition;
use Ucp\Sdk\Kernel\Operation\OperationRegistry;
use Ucp\Sdk\Kernel\Operation\ToolDescriptorGenerator;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Tests\Support\WireJson;

#[CoversClass(OperationRegistry::class)]
#[CoversClass(OperationDefinition::class)]
#[CoversClass(ToolDescriptorGenerator::class)]
final class OperationRegistryTest extends TestCase
{
    #[Test]
    public function itMatchesARouteAndBindsItsPathParameter(): void
    {
        $registry = new OperationRegistry([$this->module([
            new OperationDefinition('get_cart', 'dev.ucp.shopping.cart', 'GET', '/carts/{id}', hasPayload: false),
        ])]);

        $match = $registry->matchRoute('get', '/carts/cart%201');

        self::assertSame('get_cart', $match['definition']->name ?? null);
        self::assertSame(['id' => 'cart 1'], $match['params'] ?? null);
    }

    #[Test]
    public function itDoesNotMatchTheWrongMethodOrAnExtraSegment(): void
    {
        $registry = new OperationRegistry([$this->module([
            new OperationDefinition('get_cart', 'dev.ucp.shopping.cart', 'GET', '/carts/{id}', hasPayload: false),
        ])]);

        self::assertNull($registry->matchRoute('POST', '/carts/1'));
        self::assertNull($registry->matchRoute('GET', '/carts/1/extra'));
    }

    #[Test]
    public function itFindsAnOperationByToolNameAndByA2aAction(): void
    {
        $registry = new OperationRegistry([$this->module([
            new OperationDefinition('create_cart', 'dev.ucp.shopping.cart', 'POST', '/carts', toolName: 'ucp_create_cart', a2aActions: ['dev.ucp.shopping.cart.create']),
        ])]);

        self::assertSame('create_cart', $registry->byToolName('ucp_create_cart')?->name);
        self::assertSame('create_cart', $registry->byA2aAction('dev.ucp.shopping.cart.create')?->name);
        self::assertNull($registry->byToolName('nope'));
    }

    #[Test]
    public function itRejectsTwoOperationsWithTheSameName(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new OperationRegistry([$this->module([
            new OperationDefinition('dup', 'a', 'GET', '/a', hasPayload: false),
            new OperationDefinition('dup', 'a', 'GET', '/b', hasPayload: false),
        ])]);
    }

    #[Test]
    public function itRejectsTwoOperationsClaimingTheSameRoute(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new OperationRegistry([$this->module([
            new OperationDefinition('one', 'a', 'GET', '/same', hasPayload: false),
            new OperationDefinition('two', 'a', 'GET', '/same', hasPayload: false),
        ])]);
    }

    #[Test]
    public function itListsTheCapabilityIdsOfEveryModule(): void
    {
        $registry = new OperationRegistry([$this->module([new OperationDefinition('one', 'cap.a', 'GET', '/one', hasPayload: false)])]);

        self::assertSame(['cap.a'], $registry->capabilityIds());
    }

    #[Test]
    public function itGeneratesToolsWithAnObjectPayloadAndAnIdWhereTheRouteTakesOne(): void
    {
        $registry = new OperationRegistry([$this->module([
            new OperationDefinition('update_cart', 'cap.a', 'PUT', '/carts/{id}', description: 'Update a cart.', payloadSchema: ['type' => 'object', 'properties' => ['x' => ['type' => 'string']]]),
            new OperationDefinition('create_cart', 'cap.a', 'POST', '/carts'),
        ])]);

        $tools = (new ToolDescriptorGenerator())->generate($registry);

        self::assertSame('update_cart', $tools[0]->name);
        self::assertSame('Update a cart.', $tools[0]->description);
        self::assertSame(['id', 'payload'], WireJson::at($tools[0]->inputSchema, 'required'));
        self::assertSame('object', WireJson::at($tools[0]->inputSchema, 'properties', 'payload', 'type'));
        self::assertSame(['payload'], WireJson::at($tools[1]->inputSchema, 'required'));
        self::assertFalse(WireJson::at($tools[1]->inputSchema, 'additionalProperties'));
    }

    #[Test]
    public function itFiltersToolsByCapability(): void
    {
        $registry = new OperationRegistry([$this->module([
            new OperationDefinition('one', 'cap.a', 'GET', '/one', hasPayload: false),
            new OperationDefinition('two', 'cap.b', 'GET', '/two', hasPayload: false),
        ])]);

        $tools = (new ToolDescriptorGenerator())->generate($registry, ['cap.b']);

        self::assertCount(1, $tools);
        self::assertSame('two', $tools[0]->name);
    }

    /**
     * @param list<OperationDefinition> $definitions
     */
    private function module(array $definitions): CapabilityModuleInterface
    {
        $module = $this->createMock(CapabilityModuleInterface::class);
        $module->method('capabilities')->willReturn([]);
        $module->method('operations')->willReturn($definitions);
        $module->method('execute')->willReturnCallback(static fn (OperationCall $call, object|array $command, RequestContext $context): array => []);

        return $module;
    }
}
