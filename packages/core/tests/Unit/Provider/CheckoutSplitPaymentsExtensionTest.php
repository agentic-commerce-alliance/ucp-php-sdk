<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Provider;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Domain\Checkout\CheckoutCompleteCommand;
use Ucp\Sdk\Domain\Checkout\InstrumentGroup;
use Ucp\Sdk\Domain\Checkout\Payment;
use Ucp\Sdk\Domain\Checkout\PaymentInstrument;
use Ucp\Sdk\Domain\Checkout\SplitPaymentConfig;
use Ucp\Sdk\Domain\Common\JsonObject;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpCapability;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Protocol\ProtocolPackInterface;
use Ucp\Sdk\Provider\Extension\CheckoutNegotiation;
use Ucp\Sdk\Provider\Extension\CheckoutSplitPaymentsExtension;
use Ucp\Sdk\Provider\Extension\StoredCheckout;

#[CoversClass(CheckoutSplitPaymentsExtension::class)]
#[CoversClass(StoredCheckout::class)]
#[CoversClass(CheckoutNegotiation::class)]
#[CoversClass(SplitPaymentConfig::class)]
#[CoversClass(InstrumentGroup::class)]
final class CheckoutSplitPaymentsExtensionTest extends TestCase
{
    private const SPLIT = 'dev.ucp.common.payment.split_payments';

    private RequestContext $negotiated;

    private RequestContext $notNegotiated;

    /** @var array<string, mixed> */
    private array $session = ['totals' => [['type' => 'subtotal', 'amount' => 2500], ['type' => 'total', 'amount' => 2500]]];

    protected function setUp(): void
    {
        $pack = $this->createMock(ProtocolPackInterface::class);
        $pack->method('mapCapabilityName')->willReturnCallback(static fn (UcpCapability $capability): string => $capability->value);
        $base = new RequestContext(Transport::Rest, new HttpRequest('POST', 'https://shop.example/ucp/v1/checkout-sessions/c/complete'), RuntimeConfig::builder('https://shop.example')->build(), 'req-1', null, $pack);
        $this->negotiated = $base->withAttribute(RequestContext::ATTR_NEGOTIATED_CAPABILITIES, [self::SPLIT => [['version' => '2026-08-25']]]);
        $this->notNegotiated = $base->withAttribute(RequestContext::ATTR_NEGOTIATED_CAPABILITIES, ['dev.ucp.shopping.checkout' => [['version' => '2026-08-25']]]);
    }

    #[Test]
    public function itLeavesASingleInstrumentAlone(): void
    {
        $this->expectNotToPerformAssertions();

        $unread = new StoredCheckout(static fn (): array => self::fail('A single instrument has no sum to check against the stored session.'));

        (new CheckoutSplitPaymentsExtension())->guard($this->complete($this->card(null)), $unread, $this->negotiated);
    }

    #[Test]
    public function itIgnoresCommandsWithoutAPayment(): void
    {
        $this->expectNotToPerformAssertions();

        (new CheckoutSplitPaymentsExtension())->guard(new \stdClass(), StoredCheckout::fromWire($this->session), $this->notNegotiated);
    }

    #[Test]
    public function itRefusesSeveralInstrumentsWhenSplitPaymentsWasNotNegotiated(): void
    {
        $exception = $this->refusal(new CheckoutSplitPaymentsExtension(), $this->complete($this->card(1000), $this->gift(1500)), $this->notNegotiated);

        self::assertStringContainsString('split_payments', $exception->getMessage());
    }

    #[Test]
    public function itAcceptsInstrumentsWithoutAnAmount(): void
    {
        $this->expectNotToPerformAssertions();

        (new CheckoutSplitPaymentsExtension())->guard($this->complete($this->gift(null), $this->card(null)), StoredCheckout::fromWire($this->session), $this->negotiated);
    }

    #[Test]
    public function itLeavesTheRemainderToAnOpenAmountInstrument(): void
    {
        $this->expectNotToPerformAssertions();

        (new CheckoutSplitPaymentsExtension())->guard($this->complete($this->gift(500), $this->card(null)), StoredCheckout::fromWire($this->session), $this->negotiated);
    }

    #[Test]
    public function itAcceptsAnOpenAmountInstrumentWithNothingLeftToPay(): void
    {
        $this->expectNotToPerformAssertions();

        (new CheckoutSplitPaymentsExtension())->guard($this->complete($this->card(2500), $this->gift(null)), StoredCheckout::fromWire($this->session), $this->negotiated);
    }

    #[Test]
    public function itRefusesStatedAmountsAboveTheTotalNextToAnOpenAmountInstrument(): void
    {
        $exception = $this->refusal(new CheckoutSplitPaymentsExtension(), $this->complete($this->card(2501), $this->gift(null)), $this->negotiated);

        self::assertSame('/payment/instruments', $exception->details[0]['path'] ?? null);
        self::assertStringContainsString('2501', $exception->getMessage());
    }

    #[Test]
    public function itRefusesStatedAmountsAboveTheTotal(): void
    {
        $exception = $this->refusal(new CheckoutSplitPaymentsExtension(), $this->complete($this->card(2000), $this->gift(501)), $this->negotiated);

        self::assertStringContainsString('2501', $exception->getMessage());
    }

    #[Test]
    public function itRefusesStatedAmountsThatDoNotReachTheTotal(): void
    {
        $exception = $this->refusal(new CheckoutSplitPaymentsExtension(), $this->complete($this->card(2000), $this->gift(400)), $this->negotiated);

        self::assertSame('/payment/instruments', $exception->details[0]['path'] ?? null);
        self::assertStringContainsString('2400', $exception->getMessage());
        self::assertStringContainsString('2500', $exception->getMessage());
    }

    #[Test]
    public function itAcceptsASplitThatAddsUpToTheTotalEntryNotTheSubtotal(): void
    {
        $this->expectNotToPerformAssertions();
        $session = ['totals' => [['type' => 'subtotal', 'amount' => 1], ['type' => 'total', 'amount' => 2500]]];

        (new CheckoutSplitPaymentsExtension())->guard($this->complete($this->card(2000), $this->gift(500)), StoredCheckout::fromWire($session), $this->negotiated);
    }

    #[Test]
    public function itSkipsTheSumCheckWhenTheStoredSessionHasNoTotal(): void
    {
        $this->expectNotToPerformAssertions();
        $command = $this->complete($this->card(1), $this->gift(2));

        (new CheckoutSplitPaymentsExtension())->guard($command, null, $this->negotiated);
        (new CheckoutSplitPaymentsExtension())->guard($command, StoredCheckout::fromWire(['totals' => 'broken']), $this->negotiated);
        (new CheckoutSplitPaymentsExtension())->guard($command, StoredCheckout::fromWire(['totals' => [['type' => 'total', 'amount' => '2500']]]), $this->negotiated);
    }

    #[Test]
    public function itRefusesACombinationTheBusinessDoesNotAllow(): void
    {
        $config = new SplitPaymentConfig([[new InstrumentGroup(['card'], 1, 1), new InstrumentGroup(['bank'], 0, 1)]]);

        $exception = $this->refusal(new CheckoutSplitPaymentsExtension($config), $this->complete($this->card(2000), $this->gift(500)), $this->negotiated);

        self::assertStringContainsString('allowed combination', $exception->getMessage());
    }

    #[Test]
    public function itAcceptsACombinationTheBusinessAllows(): void
    {
        $this->expectNotToPerformAssertions();
        $config = new SplitPaymentConfig([[new InstrumentGroup(['card'], 1, 1), new InstrumentGroup(['gift_card'], 0, 2)]]);

        (new CheckoutSplitPaymentsExtension($config))->guard($this->complete($this->card(2000), $this->gift(500)), StoredCheckout::fromWire($this->session), $this->negotiated);
    }

    #[Test]
    public function itReadsTheNegotiatedMapFromAJsonObjectToo(): void
    {
        $context = $this->notNegotiated->withAttribute(RequestContext::ATTR_NEGOTIATED_CAPABILITIES, new JsonObject([self::SPLIT => []]));

        self::assertTrue(CheckoutNegotiation::isNegotiated($context, UcpCapability::PaymentSplitPayments));
        self::assertFalse(CheckoutNegotiation::isNegotiated($this->notNegotiated, UcpCapability::PaymentSplitPayments));
        self::assertFalse(CheckoutNegotiation::isNegotiated($this->notNegotiated->withAttribute(RequestContext::ATTR_NEGOTIATED_CAPABILITIES, 'x'), UcpCapability::PaymentSplitPayments));
    }

    #[Test]
    public function itRequiresAtLeastOneAllowedCombination(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new SplitPaymentConfig([]);
    }

    #[Test]
    public function itRequiresAtLeastOneTypePerInstrumentGroup(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new InstrumentGroup([]);
    }

    #[Test]
    public function itCountsInstrumentsOutsideEveryGroupAsNotCovered(): void
    {
        $config = new SplitPaymentConfig([[new InstrumentGroup(['card'])]]);

        self::assertTrue($config->allows([$this->card(1)]));
        self::assertFalse($config->allows([$this->card(1), $this->gift(1)]));
    }

    private function refusal(CheckoutSplitPaymentsExtension $extension, CheckoutCompleteCommand $command, RequestContext $context): UcpProtocolException
    {
        try {
            $extension->guard($command, StoredCheckout::fromWire($this->session), $context);
        } catch (UcpProtocolException $exception) {
            self::assertSame(ProtocolErrorCode::InvalidRequest, $exception->errorCode);

            return $exception;
        }

        self::fail('Expected the payment to be refused.');
    }

    private function complete(PaymentInstrument ...$instruments): CheckoutCompleteCommand
    {
        return new CheckoutCompleteCommand('chk_1', new Payment(array_values($instruments)));
    }

    private function card(?int $amount): PaymentInstrument
    {
        return new PaymentInstrument('pi_card', 'psp', 'card', amount: $amount);
    }

    private function gift(?int $amount): PaymentInstrument
    {
        return new PaymentInstrument('pi_gift', 'giftcards', 'gift_card', amount: $amount);
    }
}
