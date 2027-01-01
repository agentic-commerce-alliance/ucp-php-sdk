<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Protocol;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Domain\Cart\AppliedDiscount;
use Ucp\Sdk\Domain\Cart\Discounts;
use Ucp\Sdk\Domain\Checkout\Ap2Data;
use Ucp\Sdk\Domain\Checkout\Checkout;
use Ucp\Sdk\Domain\Checkout\CheckoutCompleteCommand;
use Ucp\Sdk\Domain\Checkout\CheckoutCreateCommand;
use Ucp\Sdk\Domain\Checkout\CheckoutStatus;
use Ucp\Sdk\Domain\Checkout\CheckoutUpdateCommand;
use Ucp\Sdk\Domain\Checkout\OrderConfirmation;
use Ucp\Sdk\Domain\Checkout\Payment;
use Ucp\Sdk\Domain\Checkout\PaymentInstrument;
use Ucp\Sdk\Domain\Checkout\PaymentInstrumentDisplay;
use Ucp\Sdk\Domain\Checkout\PaymentSchedule;
use Ucp\Sdk\Domain\Checkout\PaymentTerm;
use Ucp\Sdk\Domain\Common\Actions;
use Ucp\Sdk\Domain\Common\Buyer;
use Ucp\Sdk\Domain\Common\BuyerConsent;
use Ucp\Sdk\Domain\Common\ConsentPurpose;
use Ucp\Sdk\Domain\Common\ConsentSegment;
use Ucp\Sdk\Domain\Common\Context;
use Ucp\Sdk\Domain\Common\Description;
use Ucp\Sdk\Domain\Common\Item;
use Ucp\Sdk\Domain\Common\LineItem;
use Ucp\Sdk\Domain\Common\Link;
use Ucp\Sdk\Domain\Common\Message;
use Ucp\Sdk\Domain\Common\MessageType;
use Ucp\Sdk\Domain\Common\Policy;
use Ucp\Sdk\Domain\Common\Signals;
use Ucp\Sdk\Domain\Common\Total;
use Ucp\Sdk\Domain\Common\TotalLine;
use Ucp\Sdk\Error\MessageSeverity;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Kernel\Operation\OperationDefinition;
use Ucp\Sdk\Module\CheckoutModule;
use Ucp\Sdk\Protocol\Version\Checkout\AbstractCheckoutCodec;
use Ucp\Sdk\Protocol\Version\Checkout\CheckoutBuyerReader;
use Ucp\Sdk\Protocol\Version\Checkout\CheckoutBuyerWriter;
use Ucp\Sdk\Protocol\Version\Checkout\CheckoutPaymentReader;
use Ucp\Sdk\Protocol\Version\Checkout\CheckoutPaymentWriter;
use Ucp\Sdk\Protocol\Version\Checkout\CheckoutRequestReader;
use Ucp\Sdk\Protocol\Version\Checkout\CheckoutResponseWriter;
use Ucp\Sdk\Protocol\Version\Checkout\CheckoutWireStyle;
use Ucp\Sdk\Protocol\Version\Shared\WireInput;
use Ucp\Sdk\Protocol\Version\V20260408\CheckoutCodec as Codec20260408;
use Ucp\Sdk\Protocol\Version\V20260825\CheckoutCodec as Codec20260825;
use Ucp\Sdk\Protocol\WireDecoderInterface;
use Ucp\Sdk\Protocol\WireEncoderInterface;
use Ucp\Sdk\Tests\Support\PinnedSchema;
use Ucp\Sdk\Tests\Support\WireJson;

/**
 * Responses are compared with hand-written golden documents in Fixtures/Checkout/golden and
 * validated against the pinned upstream schema of the version, so the writer is judged by the
 * published contract and not by our reader.
 */
#[CoversClass(AbstractCheckoutCodec::class)]
#[CoversClass(Codec20260825::class)]
#[CoversClass(Codec20260408::class)]
#[CoversClass(Checkout::class)]
#[CoversClass(OrderConfirmation::class)]
#[CoversClass(ConsentSegment::class)]
#[CoversClass(CheckoutRequestReader::class)]
#[CoversClass(CheckoutResponseWriter::class)]
#[CoversClass(CheckoutBuyerReader::class)]
#[CoversClass(CheckoutBuyerWriter::class)]
#[CoversClass(CheckoutPaymentReader::class)]
#[CoversClass(CheckoutPaymentWriter::class)]
#[CoversClass(CheckoutWireStyle::class)]
#[CoversClass(WireInput::class)]
final class CheckoutCodecTest extends TestCase
{
    private OperationDefinition $get;

    protected function setUp(): void
    {
        $this->get = new OperationDefinition(CheckoutModule::GET, 'dev.ucp.shopping.checkout', 'GET', '/checkout-sessions/{id}');
    }

    /**
     * The last element names the extension schemas the scenario exercises. Each extension's
     * `dev.ucp.shopping.checkout` definition composes the base checkout with its own fields, so
     * validating against it checks `buyer.consent` or `payment.terms` instead of letting them pass
     * as unknown members of the open base schema.
     *
     * @return iterable<string, array{string, string, \Closure(): Checkout, list<string>}>
     */
    public static function goldenResponses(): iterable
    {
        foreach (['2026-08-25', '2026-04-08'] as $version) {
            yield 'standard ' . $version => ['standard', $version, static fn (): Checkout => self::standard(self::buyer($version === '2026-08-25')), ['shopping/buyer_consent.json']];
            yield 'discount and fulfillment ' . $version => ['discount_fulfillment', $version, static fn (): Checkout => self::standard(null, extensions: [
                'fulfillment' => ['methods' => [['id' => 'ship', 'type' => 'shipping', 'line_item_ids' => ['li_1']]]],
            ], messages: [], discounts: new Discounts(['SAVE10'], [new AppliedDiscount('10% off', 250, 'SAVE10')])), ['shopping/discount.json', 'shopping/fulfillment.json']];
            yield 'ap2 ' . $version => ['ap2', $version, static fn (): Checkout => self::standard(null, ap2: new Ap2Data('eyJhbGciOiJFZERTQSIsImtpZCI6ImJ1c2luZXNzLTEifQ..c2ln'), messages: []), [$version === '2026-08-25' ? 'common/payment_ap2_mandate.json' : 'shopping/ap2_mandate.json']];
        }

        yield 'three ds action 2026-08-25' => ['three_ds_action', '2026-08-25', static fn (): Checkout => self::standard(
            null,
            actions: Actions::threeDsChallenge('act_1', 'pi_1', 'https://acs.example/challenge'),
            payment: new Payment([new PaymentInstrument('pi_1', 'psp', 'card', display: new PaymentInstrumentDisplay('visa', '4242', 12, 2030))]),
            messages: [],
        ), ['common/payment_authentication.json']];
        yield 'split payments 2026-08-25' => ['split_payments', '2026-08-25', static fn (): Checkout => self::standard(
            null,
            payment: new Payment([
                new PaymentInstrument('pi_card', 'psp', 'card', selected: true, amount: 2000),
                new PaymentInstrument('pi_gift', 'giftcards', 'gift_card', selected: true, amount: 500),
            ]),
            messages: [],
        ), ['common/payment_split_payments.json']];
        yield 'payment terms 2026-08-25' => ['payment_terms', '2026-08-25', static fn (): Checkout => self::standard(
            null,
            payment: new Payment([], [
                new PaymentTerm('now', 'Pay now', [new PaymentSchedule('s1', 'immediate', Description::plain('Charged at once'), 2500)]),
                new PaymentTerm('net30', 'Net 30', [new PaymentSchedule('s2', 'net', Description::plain('Due in 30 days'), 2500, '2026-12-30T00:00:00Z')], Description::plain('Invoice due in 30 days')),
            ], 'net30'),
            messages: [],
        ), ['common/payment_terms.json']];
    }

    /**
     * @param \Closure(): Checkout $checkout
     * @param list<string>         $extensions
     */
    #[Test]
    #[DataProvider('goldenResponses')]
    public function itWritesTheGoldenResponseAndSatisfiesThePinnedSchema(string $scenario, string $version, \Closure $checkout, array $extensions): void
    {
        $wire = $this->encoder($version)->encode($this->get, $checkout());

        $golden = file_get_contents(dirname(__DIR__, 2) . sprintf('/Fixtures/Checkout/golden/%s.%s.json', $scenario, $version));
        self::assertIsString($golden);
        self::assertEquals(json_decode($golden, true, flags: JSON_THROW_ON_ERROR), json_decode(json_encode($wire, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR));

        $envelope = ['ucp' => ['version' => $version, 'capabilities' => ['dev.ucp.shopping.checkout' => [['version' => $version]]], 'payment_handlers' => new \stdClass()]] + $wire;
        self::assertSame([], PinnedSchema::violations($version, 'shopping/checkout.json', json_encode($envelope, JSON_THROW_ON_ERROR)));
        foreach ($extensions as $extension) {
            self::assertSame([], PinnedSchema::violations($version, $extension . '#/$defs/dev.ucp.shopping.checkout', json_encode($envelope, JSON_THROW_ON_ERROR)), $extension);
        }
    }

    #[Test]
    public function itWritesPoliciesTheOrderAndConsentSegmentsAsThePinnedSchemasSpellThem(): void
    {
        $buyer = new Buyer(consent: new BuyerConsent([new ConsentPurpose(
            'dev.ucp.consent.marketing',
            true,
            'platform',
            'Promotional communications',
            segments: [
                new ConsentSegment('dev.ucp.consent.marketing.email', true, 'platform', 'Email', [new Link('privacy_policy', 'https://shop.example/privacy', 'Privacy')]),
                new ConsentSegment('dev.ucp.consent.marketing.sms', false, 'business', 'Text messages'),
            ],
        )]));
        $checkout = new Checkout(
            'chk_1',
            CheckoutStatus::Completed,
            'EUR',
            [new LineItem('li_1', new Item('sku-1', 'Shoe', 1250), 2, [new Total('subtotal', 2500)])],
            [new Total('subtotal', 2500), new Total('total', 2500)],
            [new Link('terms_of_service', 'https://shop.example/tos')],
            buyer: $buyer,
            policies: [new Policy('dev.ucp.policy.return', Description::plain('Returns within 30 days'), ['$.line_items[0]'], 'https://shop.example/returns')],
            order: new OrderConfirmation('ord_1', 'https://shop.example/orders/ord_1', '#1001'),
        );

        foreach (['2026-08-25', '2026-04-08'] as $version) {
            $wire = $this->encoder($version)->encode($this->get, $checkout);
            $envelope = json_encode(['ucp' => ['version' => $version, 'capabilities' => ['dev.ucp.shopping.checkout' => [['version' => $version]]], 'payment_handlers' => new \stdClass()]] + $wire, JSON_THROW_ON_ERROR);

            self::assertSame([], PinnedSchema::violations($version, 'shopping/checkout.json', $envelope), $version);
            self::assertSame([], PinnedSchema::violations($version, 'shopping/buyer_consent.json#/$defs/dev.ucp.shopping.checkout', $envelope), $version);
            self::assertSame(['id' => 'ord_1', 'label' => '#1001', 'permalink_url' => 'https://shop.example/orders/ord_1'], $wire['order'], $version);
        }

        $current = $this->encoder('2026-08-25')->encode($this->get, $checkout);
        self::assertSame([['type' => 'dev.ucp.policy.return', 'description' => ['plain' => 'Returns within 30 days'], 'applies_to' => ['$.line_items[0]'], 'url' => 'https://shop.example/returns']], $current['policies']);
        self::assertSame([
            'dev.ucp.consent.marketing.email' => ['granted' => true, 'source' => 'platform', 'description' => 'Email', 'links' => [['type' => 'privacy_policy', 'url' => 'https://shop.example/privacy', 'title' => 'Privacy']]],
            'dev.ucp.consent.marketing.sms' => ['granted' => false, 'source' => 'business', 'description' => 'Text messages'],
        ], WireJson::at(WireJson::object(json_encode($current, JSON_THROW_ON_ERROR)), 'buyer', 'consent', 'dev.ucp.consent.marketing', 'segments'));
    }

    #[Test]
    public function aConsentSegmentWithAWrongTypeIsRefusedByThePinnedSchema(): void
    {
        // Negative control: proves the consent segment assertion above can fail.
        $envelope = json_encode(['ucp' => ['version' => '2026-08-25', 'capabilities' => ['dev.ucp.shopping.checkout' => [['version' => '2026-08-25']]], 'payment_handlers' => new \stdClass()], 'id' => 'chk_1', 'status' => 'incomplete', 'currency' => 'EUR', 'line_items' => [], 'totals' => [], 'links' => [], 'buyer' => ['consent' => ['dev.ucp.consent.marketing' => ['granted' => true, 'source' => 'platform', 'description' => 'x', 'segments' => ['dev.ucp.consent.marketing.sms' => ['granted' => 'no', 'source' => 'platform', 'description' => 'y']]]]]], JSON_THROW_ON_ERROR);

        self::assertNotSame([], PinnedSchema::violations('2026-08-25', 'shopping/buyer_consent.json#/$defs/dev.ucp.shopping.checkout', $envelope));
    }

    #[Test]
    public function itDropsWhatTheOlderVersionDoesNotKnowWhenWritingTheSameCheckout(): void
    {
        $checkout = self::standard(
            null,
            actions: Actions::threeDsChallenge('act_1', 'pi_1', 'https://acs.example/challenge'),
            payment: new Payment([new PaymentInstrument('pi_1', 'psp', 'card', amount: 2500)], [new PaymentTerm('now', 'Pay now', [new PaymentSchedule('s1', 'immediate', Description::plain('now'), 2500)])], 'now'),
            policies: [new Policy('dev.ucp.policy.return', Description::plain('Returns within 30 days'))],
            messages: [],
        );

        $wire = $this->encoder('2026-04-08')->encode($this->get, $checkout);

        self::assertArrayNotHasKey('actions', $wire);
        self::assertArrayNotHasKey('policies', $wire);
        self::assertIsArray($wire['payment']);
        self::assertArrayNotHasKey('terms', $wire['payment']);
        self::assertArrayNotHasKey('selected_term_id', $wire['payment']);
        self::assertIsArray($wire['payment']['instruments']);
        self::assertIsArray($wire['payment']['instruments'][0]);
        self::assertArrayNotHasKey('amount', $wire['payment']['instruments'][0]);
    }

    #[Test]
    public function itNeverEchoesAPaymentCredential(): void
    {
        $checkout = self::standard(null, payment: new Payment([new PaymentInstrument('pi_1', 'psp', 'card', ['token' => 'secret-token'])]), messages: []);

        $json = json_encode($this->encoder('2026-08-25')->encode($this->get, $checkout), JSON_THROW_ON_ERROR);

        self::assertStringNotContainsString('secret-token', $json);
        self::assertStringNotContainsString('credential', $json);
    }

    #[Test]
    #[DataProvider('versions')]
    public function itRefusesToEncodeAnythingButACheckout(string $version): void
    {
        $this->expectException(\LogicException::class);

        $this->encoder($version)->encode($this->get, new \stdClass());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function versions(): iterable
    {
        yield '2026-08-25' => ['2026-08-25'];
        yield '2026-04-08' => ['2026-04-08'];
    }

    #[Test]
    #[DataProvider('versions')]
    public function itWritesTotalLinesAndAFieldRequiredMessageLikeACart(string $version): void
    {
        $checkout = new Checkout(
            'chk_1',
            CheckoutStatus::Incomplete,
            'EUR',
            [new LineItem('li_1', new Item('sku-1', 'Shoe', 1250), 1, [new Total('total', 1250)])],
            [new Total('subtotal', 1050), new Total('tax', 200, 'Tax', [new TotalLine('VAT 19%', 200)]), new Total('total', 1250)],
            [new Link('terms_of_service', 'https://shop.example/tos')],
            messages: [Message::fieldRequired('$.buyer.email', 'Buyer email is required')],
        );

        $wire = $this->encoder($version)->encode($this->get, $checkout);

        $totals = $wire['totals'];
        self::assertIsArray($totals);
        self::assertSame('{"type":"tax","display_text":"Tax","amount":200,"lines":[{"display_text":"VAT 19%","amount":200}]}', json_encode($totals[1]));
        self::assertSame('[{"type":"error","code":"field_required","path":"$.buyer.email","content":"Buyer email is required","severity":"recoverable"}]', json_encode($wire['messages'] ?? null));
        $envelope = ['ucp' => ['version' => $version, 'capabilities' => ['dev.ucp.shopping.checkout' => [['version' => $version]]], 'payment_handlers' => new \stdClass()]] + $wire;
        self::assertSame([], PinnedSchema::violations($version, 'shopping/checkout.json', json_encode($envelope, JSON_THROW_ON_ERROR)));
    }

    #[Test]
    #[DataProvider('versions')]
    public function itSupportsTheFiveCheckoutOperationsOnly(string $version): void
    {
        $decoder = $this->decoder($version);

        foreach (CheckoutModule::OPERATIONS as $name) {
            self::assertTrue($decoder->supports(new OperationDefinition($name, 'dev.ucp.shopping.checkout', 'POST', '/x')));
        }

        self::assertFalse($decoder->supports(new OperationDefinition('create_cart', 'dev.ucp.shopping.cart', 'POST', '/x')));
    }

    #[Test]
    #[DataProvider('versions')]
    public function itDecodesGetAndCancelToAnEmptyBody(string $version): void
    {
        foreach ([CheckoutModule::GET, CheckoutModule::CANCEL] as $name) {
            $decoded = $this->decoder($version)->decode(new OperationDefinition($name, 'dev.ucp.shopping.checkout', 'GET', '/x'), []);

            self::assertEquals(new \stdClass(), $decoded);
        }
    }

    #[Test]
    #[DataProvider('versions')]
    public function itDecodesACartOnlyCreateWithoutLineItems(string $version): void
    {
        $command = $this->decode($version, CheckoutModule::CREATE, ['cart_id' => 'cart_1', 'context' => ['address_country' => 'DE'], 'signals' => ['dev.ucp.buyer_ip' => '203.0.113.7']]);

        self::assertInstanceOf(CheckoutCreateCommand::class, $command);
        self::assertSame('cart_1', $command->cartId);
        self::assertSame([], $command->lineItems);
        self::assertEquals(new Context(addressCountry: 'DE'), $command->context);
        self::assertEquals(new Signals(['dev.ucp.buyer_ip' => '203.0.113.7']), $command->signals);
    }

    /**
     * A host that keeps what the platform sent and returns it on the session. `json_decode(..., true)`
     * turns the request's `{}` into `[]`, so the round trip must still produce JSON objects.
     */
    #[Test]
    #[DataProvider('versions')]
    public function itEchoesAnEmptyContextSignalsAndAttributionAsJsonObjects(string $version): void
    {
        $request = json_decode('{"line_items":[{"item":{"id":"sku-1"},"quantity":1}],"context":{},"signals":{},"attribution":{}}', true, flags: JSON_THROW_ON_ERROR);
        $command = $this->decode($version, CheckoutModule::CREATE, $request);
        self::assertInstanceOf(CheckoutCreateCommand::class, $command);

        $checkout = new Checkout(
            'chk_1',
            CheckoutStatus::Incomplete,
            'EUR',
            [new LineItem('li_1', new Item('sku-1', 'Shoe', 1250), 1, [new Total('subtotal', 1250)])],
            [new Total('subtotal', 1250), new Total('total', 1250)],
            [new Link('terms_of_service', 'https://shop.example/tos')],
            context: $command->context,
            signals: $command->signals,
            attribution: $command->attribution,
        );

        $wire = $this->encoder($version)->encode($this->get, $checkout);

        $envelope = ['ucp' => ['version' => $version, 'capabilities' => ['dev.ucp.shopping.checkout' => [['version' => $version]]], 'payment_handlers' => new \stdClass()]] + $wire;
        self::assertSame([], PinnedSchema::violations($version, 'shopping/checkout.json', json_encode($envelope, JSON_THROW_ON_ERROR)));
    }

    /**
     * `context.location` is modelled from 2026-08-25 on (`shopping/types/context.json` of 2026-04-08
     * has no such member), so the older release reads it as an extension key and never writes the
     * modelled field.
     */
    #[Test]
    public function itReadsAndWritesContextLocationOnlyInTheNewVersion(): void
    {
        $request = ['cart_id' => 'cart_1', 'context' => ['address_country' => 'DE', 'location' => 'store_1']];

        $new = $this->decode('2026-08-25', CheckoutModule::CREATE, $request);
        $old = $this->decode('2026-04-08', CheckoutModule::CREATE, $request);
        self::assertInstanceOf(CheckoutCreateCommand::class, $new);
        self::assertInstanceOf(CheckoutCreateCommand::class, $old);
        self::assertEquals(new Context(addressCountry: 'DE', location: 'store_1'), $new->context);
        self::assertEquals(new Context(addressCountry: 'DE', extensions: ['location' => 'store_1']), $old->context);

        $checkout = new Checkout(
            'chk_1',
            CheckoutStatus::Incomplete,
            'EUR',
            [new LineItem('li_1', new Item('sku-1', 'Shoe', 1250), 1, [new Total('subtotal', 1250)])],
            [new Total('subtotal', 1250), new Total('total', 1250)],
            [new Link('terms_of_service', 'https://shop.example/tos')],
            context: new Context(addressCountry: 'DE', location: 'store_1'),
        );

        self::assertSame(['address_country' => 'DE', 'location' => 'store_1'], $this->encoder('2026-08-25')->encode($this->get, $checkout)['context'] ?? null);
        self::assertSame(['address_country' => 'DE'], $this->encoder('2026-04-08')->encode($this->get, $checkout)['context'] ?? null);
    }

    #[Test]
    #[DataProvider('versions')]
    public function itDecodesACreateWithItemsBuyerPaymentAndForeignMembers(string $version): void
    {
        $command = $this->decode($version, CheckoutModule::CREATE, [
            'line_items' => [['item' => ['id' => 'sku-1'], 'quantity' => 2, 'id' => 'li_1', 'parent_id' => 'li_0']],
            'buyer' => ['first_name' => 'Ada', 'email' => 'ada@example.com', 'vip' => true],
            'payment' => ['instruments' => [[
                'id' => 'pi_1', 'handler_id' => 'psp', 'type' => 'card', 'selected' => true, 'network' => 'visa',
                'credential' => ['token' => 't'],
                'display' => ['brand' => 'visa', 'last_digits' => '4242', 'expiry_month' => 12, 'expiry_year' => 2030, 'card_art' => 'x', 'future' => 1],
                'billing_address' => ['street_address' => '1 Main', 'address_country' => 'DE', 'postal_code' => '10115', 'company' => 'Mug Co'],
                'vendor_extra' => 'kept',
            ]]],
            'discounts' => ['codes' => ['SAVE10']],
            'ap2' => ['checkout_mandate' => 'ignored on create'],
        ]);

        self::assertInstanceOf(CheckoutCreateCommand::class, $command);
        self::assertSame('sku-1', $command->lineItems[0]->item->id);
        self::assertSame(2, $command->lineItems[0]->quantity);
        self::assertSame('li_1', $command->lineItems[0]->id);
        self::assertSame('li_0', $command->lineItems[0]->parentId);
        self::assertNotNull($command->buyer);
        self::assertSame('Ada', $command->buyer->firstName);
        self::assertSame(['vip' => true], $command->buyer->extensions);
        self::assertNotNull($command->payment);
        $instrument = $command->payment->instruments[0];
        self::assertSame(['token' => 't'], $instrument->credential);
        self::assertSame('visa', $instrument->network);
        self::assertTrue($instrument->selected);
        self::assertNotNull($instrument->display);
        self::assertSame(['future' => 1], $instrument->display->extra);
        self::assertSame('x', $instrument->display->cardArt);
        self::assertNotNull($instrument->billingAddress);
        self::assertSame('10115', $instrument->billingAddress->postalCode);
        self::assertSame('Mug Co', $instrument->billingAddress->company);
        self::assertSame(['vendor_extra' => 'kept'], $instrument->extra);
        self::assertSame(['SAVE10'], $command->discountCodes);
        self::assertSame([], $command->extensions);
    }

    #[Test]
    #[DataProvider('versions')]
    public function itKeepsTheSessionsCodesWhenAnUpdateNamesNone(string $version): void
    {
        $lineItems = [['item' => ['id' => 'sku-1'], 'quantity' => 1]];

        $withoutDiscounts = $this->decode($version, CheckoutModule::UPDATE, ['line_items' => $lineItems]);
        $withoutCodes = $this->decode($version, CheckoutModule::UPDATE, ['line_items' => $lineItems, 'discounts' => []]);

        self::assertInstanceOf(CheckoutUpdateCommand::class, $withoutDiscounts);
        self::assertNull($withoutDiscounts->discountCodes);
        self::assertInstanceOf(CheckoutUpdateCommand::class, $withoutCodes);
        self::assertNull($withoutCodes->discountCodes);
        self::assertSame([], $withoutCodes->extensions);
    }

    #[Test]
    #[DataProvider('versions')]
    public function itClearsTheCodesWhenAnUpdateSendsAnEmptyList(string $version): void
    {
        $command = $this->decode($version, CheckoutModule::UPDATE, ['line_items' => [['item' => ['id' => 'sku-1'], 'quantity' => 1]], 'discounts' => ['codes' => []]]);

        self::assertInstanceOf(CheckoutUpdateCommand::class, $command);
        self::assertSame([], $command->discountCodes);
        self::assertSame([], $command->withId('chk_1')->discountCodes);
    }

    #[Test]
    #[DataProvider('versions')]
    public function itRefusesADiscountCodeThatIsNotAString(string $version): void
    {
        $this->assertInvalid($version, CheckoutModule::CREATE, ['line_items' => [['item' => ['id' => 'sku-1'], 'quantity' => 1]], 'discounts' => ['codes' => [10]]], '/discounts/codes/0');
    }

    #[Test]
    public function itRefusesDiscountsPassedAsAnExtensionMember(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        self::standard(null, extensions: ['discounts' => ['codes' => ['SAVE10']]]);
    }

    #[Test]
    #[DataProvider('versions')]
    public function itWritesDiscountsWithoutCodesOrAppliedAsAnEmptyObject(string $version): void
    {
        $wire = $this->encoder($version)->encode($this->get, self::standard(null, messages: [], discounts: new Discounts()));

        self::assertSame('{}', json_encode($wire['discounts'], JSON_THROW_ON_ERROR));
    }

    #[Test]
    #[DataProvider('versions')]
    public function itDecodesAnUpdateAndKeepsTheBodyIdAsAFallback(string $version): void
    {
        $command = $this->decode($version, CheckoutModule::UPDATE, ['id' => 'chk_1', 'line_items' => [['item' => ['id' => 'sku-1'], 'quantity' => 1]]]);

        self::assertInstanceOf(CheckoutUpdateCommand::class, $command);
        self::assertSame('chk_1', $command->id);
        self::assertCount(1, $command->lineItems);
    }

    #[Test]
    #[DataProvider('versions')]
    public function itRequiresLineItemsOnUpdateButNotWhenCreatingFromACart(string $version): void
    {
        $this->assertInvalid($version, CheckoutModule::UPDATE, [], '/line_items');
    }

    #[Test]
    #[DataProvider('versions')]
    public function itIgnoresCartIdAndBuyerWhenCompleting(string $version): void
    {
        $command = $this->decode($version, CheckoutModule::COMPLETE, [
            'cart_id' => 'cart_other',
            'buyer' => ['email' => 'ignored@example.com'],
            'payment' => ['instruments' => [['id' => 'pi_1', 'handler_id' => 'psp', 'type' => 'card']]],
            'ap2' => ['checkout_mandate' => 'mandate-jws'],
            'discounts' => ['codes' => ['SAVE10']],
        ]);

        self::assertInstanceOf(CheckoutCompleteCommand::class, $command);
        self::assertNull($command->buyer);
        self::assertSame([], $command->extensions);
        self::assertNotNull($command->ap2);
        self::assertSame('mandate-jws', $command->ap2->checkoutMandate);
        self::assertCount(1, $command->payment->instruments);
    }

    #[Test]
    #[DataProvider('versions')]
    public function itRequiresPaymentToCompleteACheckout(string $version): void
    {
        $this->assertInvalid($version, CheckoutModule::COMPLETE, [], '/payment');
    }

    #[Test]
    public function itReadsRichConsentInTheNewVersionAndPlainFlagsInTheOldOne(): void
    {
        $rich = $this->decode('2026-08-25', CheckoutModule::CREATE, [
            'cart_id' => 'c',
            'buyer' => ['consent' => ['dev.ucp.consent.marketing' => ['granted' => true, 'source' => 'platform', 'description' => 'Promotions', 'links' => [['type' => 'privacy_policy', 'url' => 'https://shop.example/p', 'title' => 'Privacy']], 'segments' => ['dev.ucp.consent.marketing.sms' => ['granted' => false, 'source' => 'platform']]]]],
        ]);
        $legacy = $this->decode('2026-04-08', CheckoutModule::CREATE, [
            'cart_id' => 'c',
            'buyer' => ['consent' => ['analytics' => true, 'marketing' => false, 'unknown_purpose' => true]],
        ]);

        self::assertInstanceOf(CheckoutCreateCommand::class, $rich);
        self::assertInstanceOf(CheckoutCreateCommand::class, $legacy);
        self::assertNotNull($rich->buyer?->consent);
        $purpose = $rich->buyer->consent->purposes[0];
        self::assertSame(['dev.ucp.consent.marketing', true, 'platform', 'Promotions'], [$purpose->key, $purpose->granted, $purpose->source, $purpose->description]);
        self::assertEquals([new ConsentSegment('dev.ucp.consent.marketing.sms', false, 'platform')], $purpose->segments);
        self::assertSame('Privacy', $purpose->links[0]->title);
        self::assertNotNull($legacy->buyer?->consent);
        self::assertEquals([new ConsentPurpose('analytics', true), new ConsentPurpose('marketing', false)], $legacy->buyer->consent->purposes);
    }

    #[Test]
    public function itReadsSelectedTermAndInstrumentAmountOnlyInTheNewVersion(): void
    {
        $payload = ['payment' => ['selected_term_id' => 'net30', 'instruments' => [['id' => 'pi_1', 'handler_id' => 'psp', 'type' => 'card', 'amount' => 700]]]];

        $new = $this->decode('2026-08-25', CheckoutModule::UPDATE, ['line_items' => [['item' => ['id' => 's'], 'quantity' => 1]]] + $payload);
        $old = $this->decode('2026-04-08', CheckoutModule::UPDATE, ['line_items' => [['item' => ['id' => 's'], 'quantity' => 1]]] + $payload);

        self::assertInstanceOf(CheckoutUpdateCommand::class, $new);
        self::assertInstanceOf(CheckoutUpdateCommand::class, $old);
        self::assertNotNull($new->payment);
        self::assertNotNull($old->payment);
        self::assertSame('net30', $new->payment->selectedTermId);
        self::assertSame(700, $new->payment->instruments[0]->amount);
        self::assertNull($old->payment->selectedTermId);
        self::assertNull($old->payment->instruments[0]->amount);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidCreates(): iterable
    {
        yield 'no items and no cart' => [[], '/line_items'];
        yield 'line items not a list' => [['line_items' => ['a' => 1]], '/line_items'];
        yield 'line item not an object' => [['line_items' => ['x']], '/line_items/0'];
        yield 'item id missing' => [['line_items' => [['item' => [], 'quantity' => 1]]], '/line_items/0/item/id'];
        yield 'quantity not an integer' => [['cart_id' => 'c', 'line_items' => [['item' => ['id' => 'a'], 'quantity' => 'two']]], '/line_items/0/quantity'];
        yield 'buyer not an object' => [['cart_id' => 'c', 'buyer' => 'Ada'], '/buyer'];
        yield 'instrument id missing' => [['cart_id' => 'c', 'payment' => ['instruments' => [['handler_id' => 'h', 'type' => 'card']]]], '/payment/instruments/0/id'];
        yield 'instruments not a list' => [['cart_id' => 'c', 'payment' => ['instruments' => 'x']], '/payment/instruments'];
        yield 'payment not an object' => [['cart_id' => 'c', 'payment' => 'card'], '/payment'];
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[Test]
    #[DataProvider('invalidCreates')]
    public function itRefusesAnInvalidCreateWithTheJsonPointerOfTheProblem(array $payload, string $path): void
    {
        foreach (['2026-08-25', '2026-04-08'] as $version) {
            $this->assertInvalid($version, CheckoutModule::CREATE, $payload, $path);
        }
    }

    #[Test]
    public function itRefusesConsentThatIsNotGrantedOrDeniedInEitherShape(): void
    {
        $this->assertInvalid('2026-08-25', CheckoutModule::CREATE, ['cart_id' => 'c', 'buyer' => ['consent' => ['dev.ucp.consent.analytics' => ['source' => 'platform']]]], '/buyer/consent/dev.ucp.consent.analytics/granted');
        $this->assertInvalid('2026-04-08', CheckoutModule::CREATE, ['cart_id' => 'c', 'buyer' => ['consent' => ['analytics' => ['granted' => true]]]], '/buyer/consent/analytics');
    }

    #[Test]
    public function itRefusesAMalformedBodyThatIsNotAnObject(): void
    {
        $this->assertInvalid('2026-08-25', CheckoutModule::CREATE, ['not', 'an', 'object'], '');
    }

    private static function buyer(bool $rich): Buyer
    {
        $purposes = $rich ? [
            new ConsentPurpose('dev.ucp.consent.analytics', true, 'platform', 'Usage analytics to improve the shop', [new Link('privacy_policy', 'https://shop.example/privacy')]),
            new ConsentPurpose('dev.ucp.consent.marketing', false, 'business', 'Promotional communications across all channels'),
        ] : [new ConsentPurpose('analytics', true), new ConsentPurpose('marketing', false)];

        return new Buyer('Ada', 'Lovelace', 'ada@example.com', consent: new BuyerConsent($purposes));
    }

    /**
     * @param array<string, mixed>       $extensions
     * @param list<Message>|null $messages
     * @param list<Policy>              $policies
     */
    private static function standard(?Buyer $buyer, ?Actions $actions = null, ?Payment $payment = null, ?Ap2Data $ap2 = null, array $extensions = [], ?array $messages = null, array $policies = [], ?Discounts $discounts = null): Checkout
    {
        return new Checkout(
            'chk_1',
            CheckoutStatus::Incomplete,
            'EUR',
            [new LineItem('li_1', new Item('sku-1', 'Shoe', 1250, imageUrl: 'https://shop.example/shoe.png'), 2, [new Total('subtotal', 2500)])],
            [new Total('subtotal', 2500), new Total('total', 2500)],
            [new Link('terms_of_service', 'https://shop.example/tos')],
            buyer: $buyer,
            actions: $actions,
            messages: $messages ?? [new Message(MessageType::Error, 'Only 2 left.', 'out_of_stock', '$.line_items[0]', severity: MessageSeverity::Recoverable)],
            policies: $policies,
            expiresAt: '2026-12-01T10:00:00Z',
            continueUrl: 'https://shop.example/checkout/chk_1',
            payment: $payment,
            ap2: $ap2,
            extensions: $extensions,
            discounts: $discounts,
        );
    }

    private function encoder(string $version): WireEncoderInterface
    {
        return $version === '2026-08-25' ? new Codec20260825() : new Codec20260408();
    }

    private function decoder(string $version): WireDecoderInterface
    {
        return $version === '2026-08-25' ? new Codec20260825() : new Codec20260408();
    }

    /**
     * @param array<array-key, mixed> $payload
     */
    private function decode(string $version, string $operation, array $payload): object
    {
        return $this->decoder($version)->decode(new OperationDefinition($operation, 'dev.ucp.shopping.checkout', 'POST', '/x'), $payload);
    }

    /**
     * @param array<array-key, mixed> $payload
     */
    private function assertInvalid(string $version, string $operation, array $payload, string $path): void
    {
        try {
            $this->decode($version, $operation, $payload);
        } catch (UcpProtocolException $exception) {
            self::assertSame(ProtocolErrorCode::InvalidRequest, $exception->errorCode);
            self::assertSame($path, $exception->details[0]['path'] ?? null, $version . ': ' . $exception->getMessage());

            return;
        }

        self::fail(sprintf('Expected %s %s to be refused at "%s".', $version, $operation, $path));
    }
}
