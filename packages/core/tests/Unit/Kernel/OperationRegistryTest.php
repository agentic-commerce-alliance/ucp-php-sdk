<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Kernel;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Kernel\Operation\CapabilityModuleInterface;
use Ucp\Sdk\Kernel\Operation\ConfiguredCapabilityModuleInterface;
use Ucp\Sdk\Kernel\Operation\OperationCall;
use Ucp\Sdk\Kernel\Operation\OperationDefinition;
use Ucp\Sdk\Kernel\Operation\OperationRegistry;
use Ucp\Sdk\Kernel\Operation\ToolDescriptor;
use Ucp\Sdk\Kernel\Operation\ToolDescriptorGenerator;
use Ucp\Sdk\Kernel\Operation\VersionScopedModuleInterface;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Tests\Support\WireJson;

#[CoversClass(OperationRegistry::class)]
#[CoversClass(OperationDefinition::class)]
#[CoversClass(ToolDescriptorGenerator::class)]
#[CoversClass(ToolDescriptor::class)]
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
    public function itGeneratesToolsWithMetaAnIdWhereTheRouteTakesOneAndTheBodyUnderItsToolArgument(): void
    {
        $registry = new OperationRegistry([$this->module([
            new OperationDefinition('update_cart', 'cap.a', 'PUT', '/carts/{id}', description: 'Update a cart.', payloadSchema: ['type' => 'object', 'properties' => ['x' => ['type' => 'string']]], toolArgument: 'cart'),
            new OperationDefinition('create_cart', 'cap.a', 'POST', '/carts'),
            new OperationDefinition('get_cart', 'cap.a', 'GET', '/carts/{id}', hasPayload: false),
        ])]);

        $tools = (new ToolDescriptorGenerator())->generate($registry);

        self::assertSame('update_cart', $tools[0]->name);
        self::assertSame('Update a cart.', $tools[0]->description);
        self::assertSame(['meta', 'id', 'cart'], WireJson::at($tools[0]->inputSchema, 'required'));
        self::assertSame('object', WireJson::at($tools[0]->inputSchema, 'properties', 'cart', 'type'));
        self::assertSame(['ucp-agent'], WireJson::at($tools[0]->inputSchema, 'properties', 'meta', 'required'));
        self::assertSame(['meta', 'payload'], WireJson::at($tools[1]->inputSchema, 'required'));
        self::assertFalse(WireJson::at($tools[1]->inputSchema, 'additionalProperties'));
        self::assertSame(['meta', 'id'], WireJson::at($tools[2]->inputSchema, 'required'));
    }

    #[Test]
    public function itRejectsAToolArgumentThatCollidesWithMetaOrId(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Operation "create_cart" tool argument must not be empty, "meta" or "id".');

        new OperationDefinition('create_cart', 'cap.a', 'POST', '/carts', toolArgument: 'meta');
    }

    #[Test]
    public function itLooksUpAnOperationByNameAndReturnsTheModuleThatOwnsIt(): void
    {
        $definition = new OperationDefinition('one', 'cap.a', 'GET', '/one', hasPayload: false);
        $module = $this->module([$definition]);
        $registry = new OperationRegistry([$module]);

        self::assertSame($definition, $registry->get('one'));
        self::assertNull($registry->get('missing'));
        self::assertSame($module, $registry->moduleFor($definition));
    }

    #[Test]
    public function itListsCapabilitiesAModuleDeclaresEvenWithoutOperations(): void
    {
        $module = $this->createMock(CapabilityModuleInterface::class);
        $module->method('capabilities')->willReturn(['cap.declared']);
        $module->method('operations')->willReturn([]);

        self::assertSame(['cap.declared'], (new OperationRegistry([$module]))->capabilityIds());
    }

    #[Test]
    public function itRejectsAnOperationWithoutAName(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('An operation needs a name and a capability.');

        new OperationDefinition(' ', 'cap.a', 'GET', '/one');
    }

    #[Test]
    public function itRejectsAnOperationWithoutACapability(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('An operation needs a name and a capability.');

        new OperationDefinition('one', '', 'GET', '/one');
    }

    #[Test]
    public function itRejectsAPathThatDoesNotStartWithASlash(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Operation "one" path must start with "/".');

        new OperationDefinition('one', 'cap.a', 'GET', 'one');
    }

    #[Test]
    public function itRejectsASuccessStatusOutsideTwoHundred(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Operation "one" success status must be 2xx.');

        new OperationDefinition('one', 'cap.a', 'GET', '/one', successStatus: 302);
    }

    #[Test]
    public function itRejectsAnIdempotencyKeyRequirementOnANonIdempotentOperation(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Operation "one" can only require an idempotency key when it is idempotent.');

        new OperationDefinition('one', 'cap.a', 'POST', '/one', mcpRequiresIdempotencyKey: true);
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

    #[Test]
    public function aVersionScopedModuleIsServedOnlyInItsVersions(): void
    {
        $search = new OperationDefinition('search', 'cap.location', 'POST', '/search');
        $registry = new OperationRegistry([
            $this->module([new OperationDefinition('get', 'cap.catalog', 'GET', '/get', hasPayload: false)]),
            $this->scopedModule([$search], [UcpProtocolVersion::V20260825]),
        ]);

        self::assertTrue($registry->isServed($search, UcpProtocolVersion::V20260825));
        self::assertFalse($registry->isServed($search, UcpProtocolVersion::V20260408));
        self::assertSame(['get', 'search'], array_map(static fn (OperationDefinition $d): string => $d->name, $registry->servedDefinitions(UcpProtocolVersion::V20260825)));
        self::assertSame(['get'], array_map(static fn (OperationDefinition $d): string => $d->name, $registry->servedDefinitions(UcpProtocolVersion::V20260408)));
        self::assertSame(['cap.catalog', 'cap.location'], $registry->servedCapabilityIds(UcpProtocolVersion::V20260825));
        self::assertSame(['cap.catalog'], $registry->servedCapabilityIds(UcpProtocolVersion::V20260408));
    }

    #[Test]
    public function enabledCapabilitiesNarrowWhatIsServed(): void
    {
        $one = new OperationDefinition('one', 'cap.a', 'GET', '/one', hasPayload: false);
        $two = new OperationDefinition('two', 'cap.b', 'GET', '/two', hasPayload: false);
        $registry = new OperationRegistry([$this->module([$one, $two])]);

        self::assertFalse($registry->isServed($one, UcpProtocolVersion::V20260825, ['cap.b']));
        self::assertTrue($registry->isServed($two, UcpProtocolVersion::V20260825, ['cap.b']));
        self::assertSame([$two], $registry->servedDefinitions(UcpProtocolVersion::V20260825, ['cap.b']));
        self::assertSame(['cap.b'], $registry->servedCapabilityIds(UcpProtocolVersion::V20260825, ['cap.b']));
    }

    #[Test]
    public function anOperationTheRegistryDoesNotHoldIsNeverServed(): void
    {
        $registry = new OperationRegistry([]);

        self::assertFalse($registry->isServed(new OperationDefinition('ghost', 'cap.a', 'GET', '/ghost', hasPayload: false), UcpProtocolVersion::V20260825));
    }

    #[Test]
    public function aCapabilityTwoModulesOfferIsServedWhereverEitherModuleIs(): void
    {
        $registry = new OperationRegistry([
            $this->module([], ['cap.first']),
            $this->scopedModule([], [UcpProtocolVersion::V20260825], ['cap.first', 'cap.scoped', 'cap.late']),
            $this->scopedModule([], [UcpProtocolVersion::V20260408], ['cap.scoped']),
            $this->scopedModule([], [UcpProtocolVersion::V20260825], ['cap.only']),
            $this->module([], ['cap.late']),
        ]);

        self::assertSame(['cap.first', 'cap.scoped', 'cap.late'], $registry->servedCapabilityIds(UcpProtocolVersion::V20260408));
        self::assertSame(['cap.first', 'cap.scoped', 'cap.late', 'cap.only'], $registry->servedCapabilityIds(UcpProtocolVersion::V20260825));
    }

    #[Test]
    public function theFirstModuleThatConfiguresACapabilityAnswersForItsConfig(): void
    {
        $context = new RequestContext(Transport::Rest, new HttpRequest('GET', 'https://shop.example/.well-known/ucp'), RuntimeConfig::builder('https://shop.example')->build(), 'profile');
        $first = $this->createMock(ConfiguredCapabilityModuleInterface::class);
        $first->method('capabilities')->willReturn(['cap.configured']);
        $first->method('operations')->willReturn([]);
        $first->method('capabilityConfig')->with($context)->willReturn(['endpoint' => 'https://shop.example/first']);
        $second = $this->createMock(ConfiguredCapabilityModuleInterface::class);
        $second->method('capabilities')->willReturn(['cap.configured']);
        $second->method('operations')->willReturn([]);
        $second->expects(self::never())->method('capabilityConfig');

        $registry = new OperationRegistry([$this->module([], ['cap.configured', 'cap.plain']), $first, $second]);

        self::assertSame(['endpoint' => 'https://shop.example/first'], $registry->capabilityConfig('cap.configured', $context));
        self::assertNull($registry->capabilityConfig('cap.plain', $context));
        self::assertNull($registry->capabilityConfig('cap.unknown', $context));
    }

    #[Test]
    public function itFiltersToolsByVersion(): void
    {
        $registry = new OperationRegistry([
            $this->module([new OperationDefinition('one', 'cap.a', 'GET', '/one', hasPayload: false)]),
            $this->scopedModule([new OperationDefinition('two', 'cap.b', 'GET', '/two', hasPayload: false)], [UcpProtocolVersion::V20260825]),
        ]);
        $generator = new ToolDescriptorGenerator();

        self::assertSame(['one'], array_map(static fn (ToolDescriptor $t): string => $t->name, $generator->generate($registry, null, UcpProtocolVersion::V20260408)));
        self::assertSame(['one', 'two'], array_map(static fn (ToolDescriptor $t): string => $t->name, $generator->generate($registry, null, UcpProtocolVersion::V20260825)));
    }

    /**
     * @param list<OperationDefinition> $definitions
     * @param list<string> $capabilities
     */
    private function module(array $definitions, array $capabilities = []): CapabilityModuleInterface
    {
        $module = $this->createMock(CapabilityModuleInterface::class);
        $module->method('capabilities')->willReturn($capabilities);
        $module->method('operations')->willReturn($definitions);
        $module->method('execute')->willReturnCallback(static fn (OperationCall $call, object|array $command, RequestContext $context): array => []);

        return $module;
    }

    /**
     * @param list<OperationDefinition> $definitions
     * @param non-empty-list<UcpProtocolVersion> $versions
     * @param list<string> $capabilities
     */
    private function scopedModule(array $definitions, array $versions, array $capabilities = []): VersionScopedModuleInterface
    {
        $module = $this->createMock(VersionScopedModuleInterface::class);
        $module->method('capabilities')->willReturn($capabilities);
        $module->method('operations')->willReturn($definitions);
        $module->method('availableIn')->willReturn($versions);

        return $module;
    }
}
