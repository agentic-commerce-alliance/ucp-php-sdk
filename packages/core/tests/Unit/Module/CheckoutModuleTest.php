<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Module;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Config\SecurityConfig;
use Ucp\Sdk\Domain\Checkout\Checkout;
use Ucp\Sdk\Domain\Checkout\CheckoutCompleteCommand;
use Ucp\Sdk\Domain\Checkout\CheckoutCreateCommand;
use Ucp\Sdk\Domain\Checkout\CheckoutStatus;
use Ucp\Sdk\Domain\Checkout\CheckoutUpdateCommand;
use Ucp\Sdk\Domain\Checkout\Payment;
use Ucp\Sdk\Domain\Checkout\PaymentInstrument;
use Ucp\Sdk\Domain\Common\Item;
use Ucp\Sdk\Domain\Common\LineItem;
use Ucp\Sdk\Domain\Common\Link;
use Ucp\Sdk\Domain\Common\Total;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpCapability;
use Ucp\Sdk\Error\BusinessOutcomeException;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Kernel\Operation\OperationCall;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Module\Ap2MandateModule;
use Ucp\Sdk\Module\CheckoutModule;
use Ucp\Sdk\Protocol\ProtocolPackInterface;
use Ucp\Sdk\Protocol\Version\V20260825\CheckoutCodec;
use Ucp\Sdk\Provider\CheckoutProviderInterface;
use Ucp\Sdk\Provider\Extension\CheckoutAp2KeysInterface;
use Ucp\Sdk\Provider\Extension\CheckoutExtensionInterface;
use Ucp\Sdk\Provider\Extension\CheckoutSplitPaymentsExtension;
use Ucp\Sdk\Provider\Extension\StoredCheckout;
use Ucp\Sdk\Security\SdJwtMandateVerifier;
use Ucp\Sdk\Service\SystemClock;

#[CoversClass(CheckoutModule::class)]
final class CheckoutModuleTest extends TestCase
{
    /** @var CheckoutProviderInterface&MockObject */
    private CheckoutProviderInterface $provider;

    private RequestContext $context;

    private Checkout $checkout;

    protected function setUp(): void
    {
        $this->provider = $this->createMock(CheckoutProviderInterface::class);
        $this->checkout = new Checkout('chk_1', CheckoutStatus::ReadyForComplete, 'EUR', [new LineItem(null, new Item('sku-1'), 1)], [new Total('total', 500)], [new Link('terms_of_service', 'https://shop.example/tos')]);
        $pack = $this->createMock(ProtocolPackInterface::class);
        $pack->method('wireEncoder')->willReturn(new CheckoutCodec());
        $this->context = new RequestContext(Transport::Rest, new HttpRequest('POST', 'https://shop.example/ucp/v1/checkout-sessions'), RuntimeConfig::builder('https://shop.example')->build(), 'req-1', null, $pack);
    }

    #[Test]
    public function itDeclaresTheFiveRestOperationsWithTheSpecsPathsAndMethods(): void
    {
        $operations = (new CheckoutModule($this->provider))->operations();

        self::assertSame(
            [
                ['create_checkout', 'POST', '/checkout-sessions', true, 201, true],
                ['get_checkout', 'GET', '/checkout-sessions/{id}', false, 200, false],
                ['update_checkout', 'PUT', '/checkout-sessions/{id}', true, 200, true],
                ['complete_checkout', 'POST', '/checkout-sessions/{id}/complete', true, 200, true],
                ['cancel_checkout', 'POST', '/checkout-sessions/{id}/cancel', true, 200, false],
            ],
            array_map(static fn ($operation): array => [$operation->name, $operation->httpMethod, $operation->httpPath, $operation->idempotent, $operation->successStatus, $operation->hasPayload], $operations),
        );
        foreach ($operations as $operation) {
            self::assertTrue($operation->carriesPaymentHandlers, $operation->name);
            self::assertSame('dev.ucp.shopping.checkout', $operation->capability);
        }
        self::assertSame(['dev.ucp.shopping.checkout'], (new CheckoutModule($this->provider))->capabilities());
    }

    #[Test]
    public function itCreatesThroughTheProviderAfterTheGuardsRanWithoutASession(): void
    {
        $command = new CheckoutCreateCommand(cartId: 'cart_1');
        $guard = $this->createMock(CheckoutExtensionInterface::class);
        $guard->expects(self::once())->method('guard')->with($command, null, $this->context);
        $this->provider->expects(self::once())->method('create')->with($command, $this->context)->willReturn($this->checkout);

        self::assertSame($this->checkout, (new CheckoutModule($this->provider, [$guard]))->execute(new OperationCall('create_checkout', []), $command, $this->context));
    }

    #[Test]
    public function itReadsAndCancelsBySessionIdFromThePath(): void
    {
        $this->provider->expects(self::once())->method('get')->with('chk_1', $this->context)->willReturn($this->checkout);
        $this->provider->expects(self::once())->method('cancel')->with('chk_1', $this->context)->willReturn($this->checkout);
        $module = new CheckoutModule($this->provider);

        self::assertSame($this->checkout, $module->execute(new OperationCall('get_checkout', [], 'chk_1'), new \stdClass(), $this->context));
        self::assertSame($this->checkout, $module->execute(new OperationCall('cancel_checkout', [], 'chk_1'), new \stdClass(), $this->context));
    }

    #[Test]
    public function itAddressesAnUpdateToTheSessionInThePathWhateverTheBodySaid(): void
    {
        $this->provider->expects(self::once())->method('update')->with(self::callback(static fn (CheckoutUpdateCommand $command): bool => $command->id === 'chk_1'), $this->context)->willReturn($this->checkout);

        (new CheckoutModule($this->provider))->execute(new OperationCall('update_checkout', [], 'chk_1'), new CheckoutUpdateCommand('chk_other', [new LineItem(null, new Item('sku-1'), 1)]), $this->context);
    }

    #[Test]
    public function itGuardsACompletionWithTheStoredSessionInItsWireForm(): void
    {
        $this->provider->expects(self::once())->method('get')->with('chk_1')->willReturn($this->checkout);
        $seen = null;
        $guard = $this->createMock(CheckoutExtensionInterface::class);
        $guard->expects(self::once())->method('guard')->willReturnCallback(static function (object $command, ?StoredCheckout $stored) use (&$seen): void {
            self::assertInstanceOf(CheckoutCompleteCommand::class, $command);
            self::assertSame('chk_1', $command->id);
            $seen = $stored?->wire();
        });
        $this->provider->expects(self::once())->method('complete')->willReturn($this->checkout);

        (new CheckoutModule($this->provider, [$guard]))->execute(new OperationCall('complete_checkout', [], 'chk_1'), new CheckoutCompleteCommand('', new Payment()), $this->context);

        self::assertIsArray($seen);
        self::assertSame('chk_1', $seen['id']);
        self::assertSame([['type' => 'total', 'amount' => 500]], $seen['totals']);
        self::assertSame('ready_for_complete', $seen['status']);
    }

    #[Test]
    public function itCompletesASingleInstrumentPaymentWithoutReadingTheStoredSessionWhenAp2IsOff(): void
    {
        $this->provider->expects(self::never())->method('get');
        $this->provider->expects(self::once())->method('complete')->willReturn($this->checkout);
        $ap2 = new Ap2MandateModule($this->createMock(CheckoutAp2KeysInterface::class), new SdJwtMandateVerifier(new SystemClock()));
        $command = new CheckoutCompleteCommand('', new Payment([new PaymentInstrument('pi_1', 'h1', 'card', ['token' => 'tok'])]));

        $completed = (new CheckoutModule($this->provider, [$ap2, new CheckoutSplitPaymentsExtension()]))->execute(new OperationCall('complete_checkout', [], 'chk_1'), $command, $this->context);

        self::assertSame($this->checkout, $completed);
    }

    #[Test]
    public function itReadsTheStoredSessionOnceWhenAp2IsEnabledAndNegotiated(): void
    {
        $this->provider->expects(self::once())->method('get')->with('chk_1')->willReturn($this->checkout);
        $this->provider->expects(self::never())->method('complete');
        $pack = $this->createMock(ProtocolPackInterface::class);
        $pack->method('wireEncoder')->willReturn(new CheckoutCodec());
        $pack->method('mapCapabilityName')->willReturnCallback(static fn (UcpCapability $capability): string => $capability->value);
        $context = new RequestContext(
            Transport::Rest,
            new HttpRequest('POST', 'https://shop.example/ucp/v1/checkout-sessions/chk_1/complete'),
            RuntimeConfig::builder('https://shop.example')->withSecurity(new SecurityConfig(ap2Enabled: true))->build(),
            'req-1',
            null,
            $pack,
            attributes: [RequestContext::ATTR_NEGOTIATED_CAPABILITIES => [UcpCapability::PaymentAp2Mandate->value => [['version' => '2026-08-25']]]],
        );
        $ap2 = new Ap2MandateModule($this->createMock(CheckoutAp2KeysInterface::class), new SdJwtMandateVerifier(new SystemClock()));
        $command = new CheckoutCompleteCommand('', new Payment([new PaymentInstrument('pi_1', 'h1', 'card', ['token' => 'tok'])]));

        try {
            (new CheckoutModule($this->provider, [$ap2, new CheckoutSplitPaymentsExtension()]))->execute(new OperationCall('complete_checkout', [], 'chk_1'), $command, $context);
            self::fail('A completion without a checkout mandate was accepted although AP2 was negotiated.');
        } catch (BusinessOutcomeException $exception) {
            self::assertSame('mandate_required', $exception->errorCode);
        }
    }

    #[Test]
    public function itReadsTheStoredSessionOnceForAllGuardsOfACompletion(): void
    {
        $this->provider->expects(self::once())->method('get')->with('chk_1')->willReturn($this->checkout);
        $this->provider->method('complete')->willReturn($this->checkout);
        $first = $this->createMock(CheckoutExtensionInterface::class);
        $first->expects(self::once())->method('guard')->willReturnCallback(static function (object $command, ?StoredCheckout $stored): void {
            self::assertSame('chk_1', $stored?->wire()['id']);
        });
        $second = $this->createMock(CheckoutExtensionInterface::class);
        $second->expects(self::once())->method('guard')->willReturnCallback(static function (object $command, ?StoredCheckout $stored): void {
            self::assertSame('ready_for_complete', $stored?->wire()['status']);
        });

        (new CheckoutModule($this->provider, [$first, $second]))->execute(new OperationCall('complete_checkout', [], 'chk_1'), new CheckoutCompleteCommand('', new Payment()), $this->context);
    }

    #[Test]
    public function itDoesNotCompleteWhenAGuardRefuses(): void
    {
        $this->provider->expects(self::never())->method('complete');
        $guard = $this->createMock(CheckoutExtensionInterface::class);
        $guard->method('guard')->willThrowException(new \DomainException('refused'));

        $this->expectException(\DomainException::class);

        (new CheckoutModule($this->provider, [$guard]))->execute(new OperationCall('complete_checkout', [], 'chk_1'), new CheckoutCompleteCommand('', new Payment()), $this->context);
    }

    #[Test]
    public function itRefusesAnOperationOnASessionWhenThePathCarriesNoId(): void
    {
        try {
            (new CheckoutModule($this->provider))->execute(new OperationCall('get_checkout', []), new \stdClass(), $this->context);
            self::fail('Expected a protocol exception.');
        } catch (UcpProtocolException $exception) {
            self::assertSame(ProtocolErrorCode::InvalidRequest, $exception->errorCode);
            self::assertSame('/id', $exception->details[0]['path'] ?? null);
        }
    }

    #[Test]
    public function itExplainsAMissingWireDecoderInsteadOfFailingOnAType(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('wire decoder');

        (new CheckoutModule($this->provider))->execute(new OperationCall('create_checkout', []), ['cart_id' => 'x'], $this->context);
    }

    #[Test]
    public function itRejectsAnOperationOfAnotherModule(): void
    {
        $this->expectException(\LogicException::class);

        (new CheckoutModule($this->provider))->execute(new OperationCall('create_cart', []), new \stdClass(), $this->context);
    }
}
