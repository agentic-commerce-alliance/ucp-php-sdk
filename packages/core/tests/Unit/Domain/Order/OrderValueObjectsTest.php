<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Domain\Order;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Domain\Order\Order;
use Ucp\Sdk\Domain\Order\OrderAdjustment;
use Ucp\Sdk\Domain\Order\OrderExpectation;
use Ucp\Sdk\Domain\Order\OrderFulfillmentEvent;
use Ucp\Sdk\Domain\Order\OrderItem;
use Ucp\Sdk\Domain\Order\OrderLineQuantity;
use Ucp\Sdk\Domain\Order\OrderTotal;
use Ucp\Sdk\Domain\Webhook\WebhookDispatchResult;
use Ucp\Sdk\Enum\OrderAdjustmentStatus;
use Ucp\Sdk\Tests\Support\OrderFixtures;

#[CoversClass(Order::class)]
#[CoversClass(OrderItem::class)]
#[CoversClass(OrderTotal::class)]
#[CoversClass(OrderLineQuantity::class)]
#[CoversClass(OrderExpectation::class)]
#[CoversClass(OrderFulfillmentEvent::class)]
#[CoversClass(OrderAdjustment::class)]
#[CoversClass(WebhookDispatchResult::class)]
final class OrderValueObjectsTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, string, string, string}>
     */
    public static function incompleteOrders(): iterable
    {
        yield 'id' => ['', 'chk', 'https://shop.example/o', 'USD', 'order needs a id'];
        yield 'checkout id' => ['o1', ' ', 'https://shop.example/o', 'USD', 'order needs a checkout id'];
        yield 'permalink url' => ['o1', 'chk', '', 'USD', 'order needs a permalink url'];
        yield 'currency' => ['o1', 'chk', 'https://shop.example/o', '', 'order needs a currency'];
    }

    #[Test]
    #[DataProvider('incompleteOrders')]
    public function anOrderNeedsItsIdentifyingFields(string $id, string $checkoutId, string $permalink, string $currency, string $message): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        new Order($id, $checkoutId, $permalink, $currency, [], []);
    }

    #[Test]
    public function aFixtureOrderKeepsTheDataItWasBuiltFrom(): void
    {
        $order = OrderFixtures::order();

        self::assertSame('order_abc123', $order->id);
        self::assertCount(2, $order->lineItems);
        self::assertSame(-500, $order->totals[1]->amount);
        self::assertSame(OrderAdjustmentStatus::Completed, $order->adjustments[0]->status);
        self::assertSame(-1, $order->adjustments[0]->lineItems[0]->quantity);
    }

    #[Test]
    public function anItemNeedsAnId(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new OrderItem('', 'Shirt', 100);
    }

    #[Test]
    public function anItemPriceCannotBeNegative(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new OrderItem('sku', 'Shirt', -1);
    }

    #[Test]
    public function aTotalNeedsAType(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new OrderTotal('', 100);
    }

    #[Test]
    public function aLineReferenceNeedsAnId(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new OrderLineQuantity('', 1);
    }
}
