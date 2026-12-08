<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Module;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Config\SecurityConfig;
use Ucp\Sdk\Domain\Checkout\Ap2Data;
use Ucp\Sdk\Domain\Checkout\CheckoutCompleteCommand;
use Ucp\Sdk\Domain\Checkout\CheckoutCreateCommand;
use Ucp\Sdk\Domain\Checkout\Payment;
use Ucp\Sdk\Domain\Checkout\PaymentInstrument;
use Ucp\Sdk\Domain\Common\JsonObject;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Domain\Security\ManagedSigningKey;
use Ucp\Sdk\Domain\Security\MandateVerificationResult;
use Ucp\Sdk\Domain\Security\PublicSigningKey;
use Ucp\Sdk\Enum\SignatureAlgorithm;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpCapability;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Error\BusinessOutcomeException;
use Ucp\Sdk\Error\MessageSeverity;
use Ucp\Sdk\Kernel\Operation\OperationCall;
use Ucp\Sdk\Kernel\Operation\OperationDefinition;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Module\Ap2MandateModule;
use Ucp\Sdk\Protocol\ProtocolPackInterface;
use Ucp\Sdk\Protocol\Version\V20260408\ProtocolPack as Pack20260408;
use Ucp\Sdk\Provider\Extension\CheckoutAp2KeysInterface;
use Ucp\Sdk\Provider\Extension\CheckoutNegotiation;
use Ucp\Sdk\Provider\Extension\PaymentMandateVerifierInterface;
use Ucp\Sdk\Provider\Extension\StoredCheckout;
use Ucp\Sdk\Security\SdJwtMandateVerifier;
use Ucp\Sdk\Service\ClockInterface;

/**
 * The mandates and the business authorizations inside them come from
 * Fixtures/Checkout/ap2-checkout-mandate.json, minted by `sd-jwt`/`jwcrypto` and `cryptography`
 * (see generators/ap2_checkout_mandate.py), so the module is checked against tokens it did not make.
 */
#[CoversClass(Ap2MandateModule::class)]
#[CoversClass(CheckoutNegotiation::class)]
final class Ap2MandateModuleTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $fixture;

    private int $now;

    private RequestContext $context;

    /** @var list<PublicSigningKey> */
    private array $platformKeys;

    /** @var list<PublicSigningKey> */
    private array $businessKeys;

    private ManagedSigningKey $signingKey;

    private ?PaymentMandateVerifierInterface $paymentMandates = null;

    protected function setUp(): void
    {
        $this->fixture = $this->arr(json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/Fixtures/Checkout/ap2-checkout-mandate.json'), true, flags: JSON_THROW_ON_ERROR));
        $this->now = $this->int($this->fixture['minted_at']);
        $this->platformKeys = [PublicSigningKey::fromJwk($this->arr($this->fixture['platform_jwk']))];
        $this->businessKeys = [PublicSigningKey::fromJwk($this->arr($this->fixture['business_jwk']))];
        $this->signingKey = new ManagedSigningKey('business-1', SignatureAlgorithm::Ed25519, $this->str($this->fixture['business_public_pem']), $this->str($this->fixture['business_private_pem']));
        $this->context = $this->contextNegotiating(UcpCapability::PaymentAp2Mandate);
    }

    #[Test]
    public function itDeclaresTheVersionNeutralAp2CapabilityOnlyAndNoOperations(): void
    {
        $module = $this->module();

        self::assertSame(['dev.ucp.common.payment.ap2_mandate'], $module->capabilities());
        self::assertSame([], $module->operations());
    }

    #[Test]
    public function itHasNothingToExecute(): void
    {
        $this->expectException(\LogicException::class);

        $this->module()->execute(new OperationCall('x', []), new \stdClass(), $this->context);
    }

    #[Test]
    public function itAcceptsAMandateMintedByIndependentLibrariesForTheSameSession(): void
    {
        $this->module()->guard($this->complete('valid'), $this->stored(), $this->context);

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function onTwentyTwentySixApril08ItGuardsUnderTheIdThatReleaseNegotiates(): void
    {
        $context = $this->contextNegotiating(UcpCapability::Ap2MandateLegacy, new Pack20260408());

        $this->assertRefused('mandate_required', MessageSeverity::Recoverable, fn () => $this->module()->guard($this->completeWith(null), $this->stored(), $context));
    }

    #[Test]
    public function itRefusesACompletionWithoutAMandateAsRecoverable(): void
    {
        $this->assertRefused('mandate_required', MessageSeverity::Recoverable, fn () => $this->module()->guard($this->completeWith(null), $this->stored(), $this->context));
    }

    #[Test]
    public function itTreatsAnEmptyMandateStringAsMissing(): void
    {
        $this->assertRefused('mandate_required', MessageSeverity::Recoverable, fn () => $this->module()->guard($this->completeWith(''), $this->stored(), $this->context));
    }

    #[Test]
    public function itRefusesWhenThePlatformPublishedNoKey(): void
    {
        $this->platformKeys = [];

        $this->assertRefused('agent_missing_key', MessageSeverity::Unrecoverable, fn () => $this->module()->guard($this->complete('valid'), $this->stored(), $this->context));
    }

    #[Test]
    public function itRefusesAMandateSignedByAnotherKeyThanThePlatformsProfile(): void
    {
        $this->platformKeys = [PublicSigningKey::fromJwk($this->arr($this->fixture['other_platform_jwk']))];

        $this->assertRefused('mandate_invalid_signature', MessageSeverity::Unrecoverable, fn () => $this->module()->guard($this->complete('valid'), $this->stored(), $this->context));
    }

    #[Test]
    public function itRefusesAnExpiredMandateAsRecoverable(): void
    {
        $this->now = $this->int($this->fixture['exp']) + 1000;

        $this->assertRefused('mandate_expired', MessageSeverity::Recoverable, fn () => $this->module()->guard($this->complete('valid'), $this->stored(), $this->context));
    }

    #[Test]
    public function itRefusesAMandateWhoseCheckoutHasNoBusinessAuthorization(): void
    {
        $this->assertRefused('merchant_authorization_missing', MessageSeverity::Unrecoverable, fn () => $this->module()->guard($this->complete('unsigned_checkout'), $this->stored(), $this->context));
    }

    #[Test]
    public function itRefusesABusinessAuthorizationMadeWithAnotherKeyUnderTheSameKid(): void
    {
        $this->assertRefused('merchant_authorization_invalid', MessageSeverity::Unrecoverable, fn () => $this->module()->guard($this->complete('forged_authorization'), $this->stored(), $this->context));
    }

    #[Test]
    public function itRefusesACheckoutChangedAfterTheBusinessSignedIt(): void
    {
        $this->assertRefused('merchant_authorization_invalid', MessageSeverity::Unrecoverable, fn () => $this->module()->guard($this->complete('tampered_after_signing'), $this->stored(), $this->context));
    }

    #[Test]
    public function itRefusesAGenuineMandateForTotalsThatChangedSince(): void
    {
        $exception = $this->assertRefused('mandate_scope_mismatch', MessageSeverity::Unrecoverable, fn () => $this->module()->guard($this->complete('stale_totals'), $this->stored(), $this->context));

        self::assertSame('/totals', $exception->path);
    }

    #[Test]
    public function itRefusesAGenuineMandateForAnotherSession(): void
    {
        $session = $this->session();
        $session['id'] = 'chk_other';

        $exception = $this->assertRefused('mandate_scope_mismatch', MessageSeverity::Unrecoverable, fn () => $this->module()->guard($this->complete('valid'), StoredCheckout::fromWire($session), $this->context));

        self::assertSame('/id', $exception->path);
    }

    #[Test]
    public function itRefusesAGenuineMandateForOtherLineItems(): void
    {
        $session = $this->session();
        $lineItems = is_array($session['line_items'] ?? null) ? $session['line_items'] : [];
        $first = $this->arr($lineItems[0] ?? null);
        $first['quantity'] = 5;
        $lineItems[0] = $first;
        $session['line_items'] = $lineItems;

        $exception = $this->assertRefused('mandate_scope_mismatch', MessageSeverity::Unrecoverable, fn () => $this->module()->guard($this->complete('valid'), StoredCheckout::fromWire($session), $this->context));

        self::assertSame('/line_items', $exception->path);
    }

    #[Test]
    public function itChecksTheAudienceWhenConfigured(): void
    {
        $this->assertRefused('mandate_scope_mismatch', MessageSeverity::Unrecoverable, fn () => $this->module('https://other.example')->guard($this->complete('valid'), $this->stored(), $this->context));
    }

    #[Test]
    public function itAcceptsTheConfiguredAudience(): void
    {
        $this->module('https://shop.example')->guard($this->complete('valid'), $this->stored(), $this->context);

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function itLeavesCompletionAloneWhenAp2WasNotNegotiated(): void
    {
        $context = $this->context->withAttribute(RequestContext::ATTR_NEGOTIATED_CAPABILITIES, ['dev.ucp.shopping.checkout' => []]);
        $unread = new StoredCheckout(static fn (): array => self::fail('The stored session was read although AP2 was not negotiated.'));

        $this->module()->guard($this->completeWith(null), $unread, $context);

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function itLeavesCompletionAloneWhenAp2IsNotEnabledEvenIfNegotiated(): void
    {
        $context = $this->contextNegotiating(UcpCapability::PaymentAp2Mandate, ap2Enabled: false);
        $unread = new StoredCheckout(static fn (): array => self::fail('The stored session was read although AP2 is not enabled.'));

        $this->module()->guard($this->completeWith(null), $unread, $context);

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function itOnlyGuardsTheCompletionOfAnExistingSession(): void
    {
        $this->module()->guard(new CheckoutCreateCommand(cartId: 'cart_1'), null, $this->context);
        $this->module()->guard($this->completeWith(null), null, $this->context);

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function itHandsEachCredentialTokenToThePaymentMandateVerifier(): void
    {
        $verifier = $this->createMock(PaymentMandateVerifierInterface::class);
        $verifier->expects(self::once())->method('verify')->with('payment-mandate-token', $this->session(), $this->context)->willReturn(new MandateVerificationResult(true));
        $this->paymentMandates = $verifier;

        $this->module()->guard($this->complete('valid', [new PaymentInstrument('pi_1', 'h1', 'card', ['token' => 'payment-mandate-token']), new PaymentInstrument('pi_2', 'h1', 'card', ['number' => '4242'])]), $this->stored(), $this->context);
    }

    #[Test]
    public function itReadsTheStoredSessionOnceForTheTermsAndThePaymentMandate(): void
    {
        $verifier = $this->createMock(PaymentMandateVerifierInterface::class);
        $verifier->method('verify')->willReturn(new MandateVerificationResult(true));
        $this->paymentMandates = $verifier;
        $reads = 0;
        $stored = new StoredCheckout(function () use (&$reads): array {
            ++$reads;

            return $this->session();
        });

        $this->module()->guard($this->complete('valid', [new PaymentInstrument('pi_1', 'h1', 'card', ['token' => 'payment-mandate-token'])]), $stored, $this->context);

        self::assertSame(1, $reads);
    }

    #[Test]
    public function itRefusesWhenThePaymentMandateVerifierRejects(): void
    {
        $verifier = $this->createMock(PaymentMandateVerifierInterface::class);
        $verifier->method('verify')->willReturn(MandateVerificationResult::failed('mandate_expired', 'Too old.'));
        $this->paymentMandates = $verifier;

        $exception = $this->assertRefused('mandate_expired', MessageSeverity::Unrecoverable, fn () => $this->module()->guard($this->complete('valid', [new PaymentInstrument('pi_1', 'h1', 'card', ['token' => 't'])]), $this->stored(), $this->context));

        self::assertSame('Too old.', $exception->getMessage());
    }

    #[Test]
    public function itSealsACheckoutResponseWithTheSignatureAConformantSignerProduces(): void
    {
        $sealed = $this->arr($this->fixture['sealed_response']);
        $body = $this->arr($sealed['body']);
        // The assembler holds the empty handler map as a JsonObject; decoded JSON would lose it as [].
        $ucp = $this->arr($body['ucp'] ?? null);
        $ucp['payment_handlers'] = JsonObject::empty();
        $body['ucp'] = $ucp;
        $definition = new OperationDefinition('get_checkout', UcpCapability::Checkout->value, 'GET', '/checkout-sessions/{id}');

        $result = $this->module()->seal($definition, $body, $this->context);

        self::assertSame(['merchant_authorization' => $sealed['jws']], $result['ap2']);
        self::assertEquals($body, array_diff_key($result, ['ap2' => true]));
    }

    #[Test]
    public function itKeepsAnAp2MemberTheResponseAlreadyHasWhenSealing(): void
    {
        $body = $this->arr($this->arr($this->fixture['sealed_response'])['body']);
        $body['ap2'] = ['checkout_mandate' => 'echo'];

        $result = $this->module()->seal(new OperationDefinition('get_checkout', UcpCapability::Checkout->value, 'GET', '/x'), $body, $this->context);

        self::assertIsArray($result['ap2']);
        self::assertSame('echo', $result['ap2']['checkout_mandate']);
        self::assertArrayHasKey('merchant_authorization', $result['ap2']);
    }

    #[Test]
    public function itDoesNotSealResponsesOfOtherCapabilities(): void
    {
        $body = ['ucp' => ['version' => '2026-08-25'], 'id' => 'x'];

        self::assertSame($body, $this->module()->seal(new OperationDefinition('get_cart', 'dev.ucp.shopping.cart', 'GET', '/x'), $body, $this->context));
    }

    #[Test]
    public function itDoesNotSealWhenAp2WasNotNegotiated(): void
    {
        $body = ['ucp' => ['version' => '2026-08-25'], 'id' => 'x'];
        $context = $this->context->withAttribute(RequestContext::ATTR_NEGOTIATED_CAPABILITIES, []);

        self::assertSame($body, $this->module()->seal(new OperationDefinition('get_checkout', UcpCapability::Checkout->value, 'GET', '/x'), $body, $context));
    }

    #[Test]
    public function itDoesNotSealWhenAp2IsNotEnabledEvenIfNegotiated(): void
    {
        $body = ['ucp' => ['version' => '2026-08-25'], 'id' => 'x'];
        $context = $this->contextNegotiating(UcpCapability::PaymentAp2Mandate, ap2Enabled: false);

        self::assertSame($body, $this->module()->seal(new OperationDefinition('get_checkout', UcpCapability::Checkout->value, 'GET', '/x'), $body, $context));
    }

    private function module(?string $audience = null): Ap2MandateModule
    {
        $keys = $this->createMock(CheckoutAp2KeysInterface::class);
        $keys->method('signingKey')->willReturn($this->signingKey);
        $keys->method('businessKeys')->willReturn($this->businessKeys);
        $keys->method('platformKeys')->willReturn($this->platformKeys);
        $clock = $this->createMock(ClockInterface::class);
        $clock->method('now')->willReturnCallback(fn (): \DateTimeImmutable => (new \DateTimeImmutable())->setTimestamp($this->now));

        return new Ap2MandateModule($keys, new SdJwtMandateVerifier($clock), audience: $audience, paymentMandates: $this->paymentMandates);
    }

    private function contextNegotiating(UcpCapability $capability, ?ProtocolPackInterface $pack = null, bool $ap2Enabled = true): RequestContext
    {
        if ($pack === null) {
            $pack = $this->createMock(ProtocolPackInterface::class);
            $pack->method('version')->willReturn(UcpProtocolVersion::V20260825);
            $pack->method('mapCapabilityName')->willReturnCallback(static fn (UcpCapability $cap): string => $cap->value);
        }

        return new RequestContext(
            Transport::Rest,
            new HttpRequest('POST', 'https://shop.example/ucp/v1/checkout-sessions/chk_ap2/complete'),
            RuntimeConfig::builder('https://shop.example')->withSecurity(new SecurityConfig(ap2Enabled: $ap2Enabled))->build(),
            'req-1',
            null,
            $pack,
            attributes: [RequestContext::ATTR_NEGOTIATED_CAPABILITIES => [$capability->value => [['version' => '2026-08-25']]]],
        );
    }

    /**
     * @param list<PaymentInstrument> $instruments
     */
    private function complete(string $mandate, array $instruments = []): CheckoutCompleteCommand
    {
        $mandates = $this->arr($this->fixture['mandates']);

        return $this->completeWith($this->str($mandates[$mandate]), $instruments);
    }

    /**
     * @param list<PaymentInstrument> $instruments
     */
    private function completeWith(?string $mandate, array $instruments = []): CheckoutCompleteCommand
    {
        return new CheckoutCompleteCommand('chk_ap2', new Payment($instruments), new Ap2Data(null, $mandate));
    }

    /**
     * @return array<string, mixed> the stored session as its wire form, which the guard compares against
     */
    private function session(): array
    {
        return $this->arr($this->fixture['session']);
    }

    private function stored(): StoredCheckout
    {
        return StoredCheckout::fromWire($this->session());
    }

    private function assertRefused(string $code, MessageSeverity $severity, callable $action): BusinessOutcomeException
    {
        try {
            $action();
        } catch (BusinessOutcomeException $exception) {
            self::assertSame($code, $exception->errorCode);
            self::assertSame($severity, $exception->severity);

            return $exception;
        }

        self::fail('Expected the completion to be refused with ' . $code . '.');
    }

    /**
     * @return array<string, mixed>
     */
    private function arr(mixed $value): array
    {
        self::assertIsArray($value);
        $result = [];

        foreach ($value as $key => $item) {
            $result[(string) $key] = $item;
        }

        return $result;
    }

    private function str(mixed $value): string
    {
        self::assertIsString($value);

        return $value;
    }

    private function int(mixed $value): int
    {
        self::assertIsInt($value);

        return $value;
    }
}
