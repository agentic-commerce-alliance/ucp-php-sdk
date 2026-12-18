<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Domain\Checkout;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Domain\Checkout\AvailablePaymentInstrument;
use Ucp\Sdk\Domain\Checkout\OrderConfirmation;
use Ucp\Sdk\Domain\Common\ConsentSegment;
use Ucp\Sdk\Tests\Support\PinnedSchema;

#[CoversClass(AvailablePaymentInstrument::class)]
#[CoversClass(OrderConfirmation::class)]
#[CoversClass(ConsentSegment::class)]
final class CheckoutValueObjectsTest extends TestCase
{
    #[Test]
    public function anInstrumentWithoutConstraintsWritesOnlyItsTypeInEitherVersion(): void
    {
        $wire = (new AvailablePaymentInstrument('card'))->toWire();

        self::assertSame(['type' => 'card'], $wire);
        self::assertSame([], PinnedSchema::violations('2026-08-25', 'common/types/available_payment_instrument.json', json_encode($wire, \JSON_THROW_ON_ERROR)));
        self::assertSame([], PinnedSchema::violations('2026-04-08', 'shopping/types/available_payment_instrument.json', json_encode($wire, \JSON_THROW_ON_ERROR)));
    }

    #[Test]
    public function anInstrumentWritesAConstraintExpressionAsTheNewerVersionSpellsIt(): void
    {
        $wire = (new AvailablePaymentInstrument('card', ['properties' => ['brand' => ['enum' => ['visa', 'mastercard']]]]))->toWire();

        self::assertSame(['type' => 'card', 'constraints' => ['properties' => ['brand' => ['enum' => ['visa', 'mastercard']]]]], $wire);
        self::assertSame([], PinnedSchema::violations('2026-08-25', 'common/types/available_payment_instrument.json', json_encode($wire, \JSON_THROW_ON_ERROR)));
    }

    #[Test]
    public function theNewerSchemaRefusesConstraintsThatAreNotAConstraintExpression(): void
    {
        // Negative control: 2026-04-08 accepts any constraints object, 2026-08-25 does not.
        $wire = json_encode((new AvailablePaymentInstrument('card', ['brands' => ['visa']]))->toWire(), \JSON_THROW_ON_ERROR);

        self::assertSame([], PinnedSchema::violations('2026-04-08', 'shopping/types/available_payment_instrument.json', $wire));
        self::assertNotSame([], PinnedSchema::violations('2026-08-25', 'common/types/available_payment_instrument.json', $wire));
    }

    #[Test]
    public function anInstrumentNeedsAType(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new AvailablePaymentInstrument(' ');
    }

    #[Test]
    public function anOrderConfirmationNeedsAnId(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new OrderConfirmation('', 'https://shop.example/orders/1');
    }

    #[Test]
    public function anOrderConfirmationNeedsAPermalink(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new OrderConfirmation('ord_1', ' ');
    }

    #[Test]
    public function aConsentSegmentNeedsAKey(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new ConsentSegment('', true);
    }
}
