<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Domain\Order;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Domain\Order\OrderItem;
use Ucp\Sdk\Domain\Order\OrderLineItem;
use Ucp\Sdk\Domain\Order\OrderQuantity;
use Ucp\Sdk\Enum\OrderLineStatus;

#[CoversClass(OrderQuantity::class)]
#[CoversClass(OrderLineItem::class)]
final class OrderQuantityTest extends TestCase
{
    /**
     * @return iterable<string, array{int, int, OrderLineStatus}>
     */
    public static function statuses(): iterable
    {
        yield 'nothing shipped' => [2, 0, OrderLineStatus::Processing];
        yield 'some shipped' => [3, 1, OrderLineStatus::Partial];
        yield 'all shipped' => [2, 2, OrderLineStatus::Fulfilled];
        yield 'more shipped than active after a cancellation' => [1, 2, OrderLineStatus::Fulfilled];
        yield 'cancelled before shipping' => [0, 0, OrderLineStatus::Removed];
        yield 'every unit returned after shipping' => [0, 2, OrderLineStatus::Removed];
    }

    #[Test]
    #[DataProvider('statuses')]
    public function theStatusIsDerivedFromTheQuantities(int $total, int $fulfilled, OrderLineStatus $expected): void
    {
        $line = new OrderLineItem('li_1', new OrderItem('sku', 'Shirt', 100), new OrderQuantity(3, $total, $fulfilled));

        self::assertSame($expected, $line->quantity->status());
        self::assertSame($expected, $line->status());
    }

    #[Test]
    public function theOriginalQuantityIsOptional(): void
    {
        self::assertNull((new OrderQuantity(null, 1, 0))->original);
    }

    #[Test]
    public function aNegativeQuantityIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('"fulfilled"');

        new OrderQuantity(1, 1, -1);
    }

    #[Test]
    public function aQuantityBeyondTheWireIntegerRangeIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('"original"');

        new OrderQuantity(9007199254740992, 1, 0);
    }

    #[Test]
    public function aLineWithoutAnIdIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new OrderLineItem(' ', new OrderItem('sku', 'Shirt', 100), new OrderQuantity(1, 1, 0));
    }
}
