<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Module;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Config\ProtocolConfig;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Config\SecurityConfig;
use Ucp\Sdk\Config\TransportConfig;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpCapability;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\ResourceNotFoundException;
use Ucp\Sdk\Kernel\Operation\OperationCall;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Module\OrderModule;
use Ucp\Sdk\Provider\OrderProviderInterface;
use Ucp\Sdk\Tests\Support\OrderFixtures;

#[CoversClass(OrderModule::class)]
final class OrderModuleTest extends TestCase
{
    private OrderProviderInterface&MockObject $orders;

    private RequestContext $context;

    protected function setUp(): void
    {
        $this->orders = $this->createMock(OrderProviderInterface::class);
        $config = new RuntimeConfig(new ProtocolConfig('https://shop.example'), new SecurityConfig(), new TransportConfig([Transport::Rest]));
        $this->context = new RequestContext(Transport::Rest, new HttpRequest('GET', 'https://shop.example/ucp/v1/orders/order_abc123'), $config, 'req');
    }

    #[Test]
    public function itDeclaresGetOrderAsAnIdAddressedReadOfTheOrderCapability(): void
    {
        $module = new OrderModule($this->orders);
        $definition = $module->operations()[0];

        self::assertSame([UcpCapability::Order->value], $module->capabilities());
        self::assertCount(1, $module->operations());
        self::assertSame('get_order', $definition->name);
        self::assertSame('GET', $definition->httpMethod);
        self::assertSame('/orders/{id}', $definition->httpPath);
        self::assertTrue($definition->takesId());
        self::assertFalse($definition->hasPayload);
        self::assertFalse($definition->idempotent);
        self::assertSame(200, $definition->successStatus);
    }

    #[Test]
    public function itReturnsTheOrderTheProviderFinds(): void
    {
        $order = OrderFixtures::order();
        $this->orders->method('find')->with('order_abc123', $this->context)->willReturn($order);
        $module = new OrderModule($this->orders);

        self::assertSame($order, $module->execute(new OperationCall('get_order', [], 'order_abc123'), [], $this->context));
    }

    #[Test]
    public function aMissingOrderIsANotFoundOutcome(): void
    {
        $this->orders->method('find')->willReturn(null);

        try {
            (new OrderModule($this->orders))->execute(new OperationCall('get_order', [], 'order_nope'), [], $this->context);
            self::fail('A missing order must throw.');
        } catch (ResourceNotFoundException $outcome) {
            self::assertSame(ProtocolErrorCode::NotFound, $outcome->errorCode);
            self::assertStringContainsString('order_nope', $outcome->getMessage());
        }
    }

    #[Test]
    public function aCallWithoutAnIdIsNotFoundAndNeverAsksTheProvider(): void
    {
        $this->orders->expects(self::never())->method('find');

        $this->expectException(ResourceNotFoundException::class);

        (new OrderModule($this->orders))->execute(new OperationCall('get_order'), [], $this->context);
    }
}
