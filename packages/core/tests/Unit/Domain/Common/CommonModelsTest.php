<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Domain\Common;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Domain\Common\ActionInstance;
use Ucp\Sdk\Domain\Common\Actions;
use Ucp\Sdk\Domain\Common\Address;
use Ucp\Sdk\Domain\Common\Attribution;
use Ucp\Sdk\Domain\Common\Buyer;
use Ucp\Sdk\Domain\Common\Context;
use Ucp\Sdk\Domain\Common\Description;
use Ucp\Sdk\Domain\Common\Item;
use Ucp\Sdk\Domain\Common\LineItem;
use Ucp\Sdk\Domain\Common\Link;
use Ucp\Sdk\Domain\Common\Measure;
use Ucp\Sdk\Domain\Common\Media;
use Ucp\Sdk\Domain\Common\MediaPreview;
use Ucp\Sdk\Domain\Common\MediaSource;
use Ucp\Sdk\Domain\Common\Message;
use Ucp\Sdk\Domain\Common\MessageType;
use Ucp\Sdk\Domain\Common\Money;
use Ucp\Sdk\Domain\Common\PaymentContext;
use Ucp\Sdk\Domain\Common\Policy;
use Ucp\Sdk\Domain\Common\QuantityUnit;
use Ucp\Sdk\Domain\Common\Signals;
use Ucp\Sdk\Domain\Common\Total;
use Ucp\Sdk\Domain\Common\TotalLine;
use Ucp\Sdk\Domain\Common\Unit;
use Ucp\Sdk\Domain\Common\UnitPrice;
use Ucp\Sdk\Error\MessageSeverity;

#[CoversClass(ActionInstance::class)]
#[CoversClass(Actions::class)]
#[CoversClass(Address::class)]
#[CoversClass(Attribution::class)]
#[CoversClass(Buyer::class)]
#[CoversClass(Context::class)]
#[CoversClass(Description::class)]
#[CoversClass(Item::class)]
#[CoversClass(LineItem::class)]
#[CoversClass(Link::class)]
#[CoversClass(Measure::class)]
#[CoversClass(Media::class)]
#[CoversClass(MediaPreview::class)]
#[CoversClass(MediaSource::class)]
#[CoversClass(Message::class)]
#[CoversClass(Money::class)]
#[CoversClass(PaymentContext::class)]
#[CoversClass(Policy::class)]
#[CoversClass(QuantityUnit::class)]
#[CoversClass(Signals::class)]
#[CoversClass(Total::class)]
#[CoversClass(TotalLine::class)]
#[CoversClass(Unit::class)]
#[CoversClass(UnitPrice::class)]
final class CommonModelsTest extends TestCase
{
    /**
     * @return iterable<string, array{\Closure(): object}>
     */
    public static function invalidModels(): iterable
    {
        yield 'negative money' => [static fn (): object => new Money(-1, 'EUR')];
        yield 'lower case currency' => [static fn (): object => new Money(1, 'eur')];
        yield 'four letter currency' => [static fn (): object => new Money(1, 'EURO')];
        yield 'description without a rendering' => [static fn (): object => new Description()];
        yield 'item without an id' => [static fn (): object => new Item(' ')];
        yield 'line item with zero quantity' => [static fn (): object => new LineItem(null, new Item('a'), 0)];
        yield 'info-less warning without a code' => [static fn (): object => new Message(MessageType::Warning, 'careful')];
        yield 'error without a severity' => [static fn (): object => new Message(MessageType::Error, 'bad', 'out_of_stock')];
        yield 'message with an unknown content type' => [static fn (): object => new Message(MessageType::Info, 'x', contentType: 'html')];
        yield 'unit without a code' => [static fn (): object => new Unit('', 'x')];
        yield 'unit with a negative scale' => [static fn (): object => new Unit('kg', 'kg', -1)];
        yield 'unit with a scale above 15' => [static fn (): object => new Unit('kg', 'kg', 16)];
        yield 'pieces with a decimal scale' => [static fn (): object => new Unit('C62', 'pieces', 2)];
        yield 'quantity unit with a zero increment' => [static fn (): object => new QuantityUnit(new Unit('kg', 'kg'), 0)];
        yield 'policy without a type' => [static fn (): object => new Policy(' ', Description::plain('x'))];
        yield 'total without a type' => [static fn (): object => new Total('', 1)];
        yield 'action instance without an id' => [static fn (): object => new ActionInstance('')];
        yield 'action without instances' => [static fn (): object => new Actions(['com.example.pay' => []])];
        yield 'action with a blank key' => [static fn (): object => new Actions([' ' => [new ActionInstance('a1')]])];
    }

    /**
     * @param \Closure(): object $build
     */
    #[Test]
    #[DataProvider('invalidModels')]
    public function itRefusesAModelThatBreaksItsInvariant(\Closure $build): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $build();
    }

    #[Test]
    public function itAcceptsTheBoundaryValues(): void
    {
        self::assertSame(0, (new Money(0, 'EUR'))->amount);
        self::assertSame(15, (new Unit('kg', 'kg', 15))->scale);
        self::assertSame(0, (new Unit('C62', 'pieces'))->scale);
        self::assertSame('x', Description::plain('x')->plain);
        self::assertSame('<p>x</p>', (new Description(html: '<p>x</p>'))->html);
        self::assertSame('bad', (new Message(MessageType::Error, 'bad', 'oops', severity: MessageSeverity::Recoverable))->content);
        self::assertSame('warn', (new Message(MessageType::Warning, 'careful', 'warn'))->code);
    }

    #[Test]
    public function anEmptyActionsCollectionReportsItself(): void
    {
        self::assertTrue((new Actions())->isEmpty());
        self::assertFalse((new Actions(['com.example.pay' => [new ActionInstance('a1')]]))->isEmpty());
    }

    #[Test]
    public function theThreeDsNamedConstructorsKeyOneInstanceByTheirActionType(): void
    {
        $collection = Actions::deviceDataCollection('act_1', 'pi_1', 'https://acs.example/ddc');
        $challenge = Actions::threeDsChallenge('act_2', 'pi_1', 'https://acs.example/challenge');

        self::assertEquals(
            ['dev.ucp.common.payment.device_data_collection' => [new ActionInstance('act_1', ['payment_instrument_id' => 'pi_1', 'url' => 'https://acs.example/ddc'])]],
            $collection->byKey,
        );
        self::assertEquals(
            ['dev.ucp.common.payment.three_ds_challenge' => [new ActionInstance('act_2', ['payment_instrument_id' => 'pi_1', 'url' => 'https://acs.example/challenge'])]],
            $challenge->byKey,
        );
    }

    #[Test]
    public function signalsExposeTheTwoWellKnownKeys(): void
    {
        $signals = new Signals(['dev.ucp.buyer_ip' => '203.0.113.7', 'dev.ucp.user_agent' => 'curl/8']);

        self::assertSame('203.0.113.7', $signals->buyerIp());
        self::assertSame('curl/8', $signals->userAgent());
        self::assertNull((new Signals())->buyerIp());
        self::assertNull((new Signals())->userAgent());
        self::assertNull((new Signals(['dev.ucp.buyer_ip' => 5, 'dev.ucp.user_agent' => ['x']]))->buyerIp());
        self::assertNull((new Signals(['dev.ucp.user_agent' => ['x']]))->userAgent());
    }

    #[Test]
    public function theValueModelsHoldWhatTheyAreGiven(): void
    {
        $unit = new Unit('l', 'litre', 3);
        $price = new UnitPrice(new Money(100, 'EUR'), new Measure($unit, 500), new Measure($unit, 1000));
        $line = new LineItem('li', new Item('sku', 'Mug', 100, new QuantityUnit($unit, 2), $price, 'https://x.example/i.png'), 3, [new Total('total', 300, 'Total', [new TotalLine('Mug', 300)])], 'parent');
        $media = new Media('video', 'https://x.example/v.mp4', 'alt', 'name', 10, 20, 30, new MediaPreview('https://x.example/p.jpg', 1, 2), [new MediaSource('https://x.example/v.webm', 'video/webm', 'webm', 3, 4, 5)]);

        self::assertSame(500, $price->measure->value);
        self::assertSame(2, $line->item->quantityUnit?->increment);
        self::assertSame('parent', $line->parentId);
        self::assertSame(300, $line->totals[0]->lines[0]->amount);
        self::assertSame(5, $media->sources[0]->filesize);
        self::assertSame(2, $media->preview?->height);
        self::assertSame('T', (new Link('t', 'https://x.example', 'T'))->title);
        self::assertSame(['a' => 'b'], (new Attribution(['a' => 'b']))->values);
        self::assertSame('Jane', (new Buyer('Jane', 'Doe', 'j@x.example', '+49', ['k' => 'v']))->firstName);
        self::assertSame('DE', (new Context('DE', 'BE', '10115', 'Berlin', 'browsing', 'de', 'EUR', ['a'], [new PaymentContext('p')], ['e' => 1]))->addressCountry);
        self::assertSame('h', (new PaymentContext('h', ['card']))->handler);
        self::assertSame('Berlin', (new Address('1 Main St', null, 'Berlin'))->addressLocality);
    }
}
