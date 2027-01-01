<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Kernel;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Config\TransportConfig;
use Ucp\Sdk\Domain\Cart\Cart;
use Ucp\Sdk\Domain\Cart\CartReference;
use Ucp\Sdk\Domain\Cart\Discounts;
use Ucp\Sdk\Domain\Checkout\Checkout;
use Ucp\Sdk\Domain\Checkout\CheckoutStatus;
use Ucp\Sdk\Domain\Common\EmbeddedSession;
use Ucp\Sdk\Domain\Common\Item;
use Ucp\Sdk\Domain\Common\LineItem;
use Ucp\Sdk\Domain\Common\Link;
use Ucp\Sdk\Domain\Common\Total;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Kernel\Operation\OperationCall;
use Ucp\Sdk\Kernel\Operation\OperationRegistry;
use Ucp\Sdk\Kernel\Operation\UcpOperationBus;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Kernel\ResponseEnvelopeAssembler;
use Ucp\Sdk\Module\CartModule;
use Ucp\Sdk\Module\CheckoutModule;
use Ucp\Sdk\Protocol\Version\V20260408\ProtocolPack as Pack20260408;
use Ucp\Sdk\Protocol\Version\V20260825\ProtocolPack as Pack20260825;
use Ucp\Sdk\Provider\CartProviderInterface;
use Ucp\Sdk\Provider\CheckoutProviderInterface;
use Ucp\Sdk\Service\SchemaValidatorInterface;
use Ucp\Sdk\Tests\Support\PinnedSchema;
use Ucp\Sdk\Tests\Support\WireJson;

/**
 * A cart or checkout session the business offers for embedding carries
 * `ucp.services["dev.ucp.shopping"]` with an embedded binding and `config.delegate`
 * (checkout/embedded.md "Per-Checkout Configuration", cart/embedded.md "Per-Cart Configuration").
 * The output is checked against the pinned response schemas of both versions.
 */
#[CoversClass(ResponseEnvelopeAssembler::class)]
#[CoversClass(UcpOperationBus::class)]
#[CoversClass(EmbeddedSession::class)]
final class EmbeddedServiceBindingTest extends TestCase
{
    private ?EmbeddedSession $embedded = null;

    /** @var list<Transport> */
    private array $transports = [Transport::Rest, Transport::Embedded];

    /**
     * @return iterable<string, array{UcpProtocolVersion}>
     */
    public static function versions(): iterable
    {
        yield '2026-08-25' => [UcpProtocolVersion::V20260825];
        yield '2026-04-08' => [UcpProtocolVersion::V20260408];
    }

    #[Test]
    #[DataProvider('versions')]
    public function anEmbeddableCheckoutCarriesTheEmbeddedBindingWithItsDelegations(UcpProtocolVersion $version): void
    {
        $this->embedded = new EmbeddedSession(['payment.credential', 'window.open'], ['light', 'dark']);

        $body = $this->checkoutResponse($version);

        self::assertSame(
            [['version' => $version->value, 'transport' => 'embedded', 'config' => ['delegate' => ['payment.credential', 'window.open'], 'color_scheme' => ['light', 'dark']]]],
            WireJson::at($body, 'ucp', 'services', 'dev.ucp.shopping'),
        );
        self::assertSame([], PinnedSchema::violations($version->value, 'shopping/checkout.json', json_encode($body, \JSON_THROW_ON_ERROR)));
    }

    #[Test]
    #[DataProvider('versions')]
    public function anEmbeddableCartCarriesTheBindingWithAnEmptyDelegateListAndNoColorScheme(UcpProtocolVersion $version): void
    {
        $this->embedded = new EmbeddedSession();

        $body = $this->cartResponse($version);

        self::assertSame(
            [['version' => $version->value, 'transport' => 'embedded', 'config' => ['delegate' => []]]],
            WireJson::at($body, 'ucp', 'services', 'dev.ucp.shopping'),
        );
        self::assertSame([], PinnedSchema::violations($version->value, 'shopping/cart.json', json_encode($body, \JSON_THROW_ON_ERROR)));
    }

    #[Test]
    public function theServicesComeBetweenTheVersionAndTheCapabilities(): void
    {
        $this->embedded = new EmbeddedSession(['window.open']);

        $body = $this->checkoutResponse(UcpProtocolVersion::V20260825);

        self::assertIsArray($body['ucp']);
        self::assertSame(['version', 'services', 'capabilities', 'payment_handlers'], array_keys($body['ucp']));
    }

    #[Test]
    public function aSessionWithoutAnEmbeddedBindingIsRedirectOnly(): void
    {
        $body = $this->checkoutResponse(UcpProtocolVersion::V20260825);

        self::assertFalse(WireJson::has($body, 'ucp', 'services'));
    }

    #[Test]
    public function noBindingIsWrittenWhileTheEmbeddedTransportIsDisabled(): void
    {
        $this->embedded = new EmbeddedSession(['window.open']);
        $this->transports = [Transport::Rest];

        $body = $this->cartResponse(UcpProtocolVersion::V20260825);

        self::assertFalse(WireJson::has($body, 'ucp', 'services'));
    }

    #[Test]
    public function aCartKeepsItsEmbeddedBindingWhenDiscountsAreAdded(): void
    {
        $this->embedded = new EmbeddedSession(['window.open']);

        $cart = $this->cart()->withDiscounts(new Discounts());

        self::assertSame($this->embedded, $cart->embedded);
    }

    #[Test]
    public function anEmbeddedCheckoutNeedsAContinueUrl(): void
    {
        $this->expectExceptionMessage('An embedded checkout needs a continue_url to embed.');

        new Checkout('chk_1', CheckoutStatus::Incomplete, 'EUR', [], [], [], embedded: new EmbeddedSession());
    }

    #[Test]
    public function anEmbeddedCheckoutRefusesAnEmptyContinueUrl(): void
    {
        $this->expectExceptionMessage('An embedded checkout needs a continue_url to embed.');

        new Checkout('chk_1', CheckoutStatus::Incomplete, 'EUR', [], [], [], continueUrl: '', embedded: new EmbeddedSession());
    }

    #[Test]
    public function anEmbeddedCartNeedsAContinueUrl(): void
    {
        $this->expectExceptionMessage('An embedded cart needs a continue_url to embed.');

        new Cart('cart_1', [], 'EUR', [], embedded: new EmbeddedSession());
    }

    #[Test]
    public function anEmbeddedCartRefusesAnEmptyContinueUrl(): void
    {
        $this->expectExceptionMessage('An embedded cart needs a continue_url to embed.');

        new Cart('cart_1', [], 'EUR', [], continueUrl: '', embedded: new EmbeddedSession());
    }

    #[Test]
    public function anEmptyDelegationIsRefused(): void
    {
        $this->expectExceptionMessage('An embedded delegation must not be empty.');

        new EmbeddedSession([' ']);
    }

    #[Test]
    public function aColorSchemeOutsideLightAndDarkIsRefused(): void
    {
        $this->expectExceptionMessage('Unknown embedded color scheme "sepia"; use "light" or "dark".');

        new EmbeddedSession([], ['sepia']);
    }

    /**
     * @return array<array-key, mixed>
     */
    private function checkoutResponse(UcpProtocolVersion $version): array
    {
        $checkout = new Checkout(
            'chk_1',
            CheckoutStatus::Incomplete,
            'EUR',
            [new LineItem('li_1', new Item('sku_1', 'Mug', 1250), 2, [new Total('subtotal', 2500)])],
            [new Total('subtotal', 2500), new Total('total', 2500)],
            [new Link('terms_of_service', 'https://shop.example/tos')],
            continueUrl: 'https://shop.example/checkout/chk_1',
            embedded: $this->embedded,
        );
        $provider = $this->createMock(CheckoutProviderInterface::class);
        $provider->method('get')->willReturn($checkout);

        return $this->bus(new CheckoutModule($provider))->execute(new OperationCall(CheckoutModule::GET, [], 'chk_1'), $this->context($version))->body;
    }

    /**
     * @return array<array-key, mixed>
     */
    private function cartResponse(UcpProtocolVersion $version): array
    {
        $provider = $this->createMock(CartProviderInterface::class);
        $provider->method('get')->with(self::equalTo(new CartReference('cart_1')))->willReturn($this->cart());

        return $this->bus(new CartModule($provider))->execute(new OperationCall(CartModule::GET, [], 'cart_1'), $this->context($version))->body;
    }

    private function cart(): Cart
    {
        return new Cart(
            'cart_1',
            [new LineItem('li_1', new Item('sku_1', 'Mug', 1250), 2, [new Total('subtotal', 2500)])],
            'EUR',
            [new Total('subtotal', 2500), new Total('total', 2500)],
            continueUrl: 'https://shop.example/cart/cart_1',
            embedded: $this->embedded,
        );
    }

    private function bus(CartModule|CheckoutModule $module): UcpOperationBus
    {
        $validator = $this->createMock(SchemaValidatorInterface::class);
        $validator->method('validate')->willReturn([]);

        return new UcpOperationBus(new OperationRegistry([$module]), $validator, new ResponseEnvelopeAssembler());
    }

    private function context(UcpProtocolVersion $version): RequestContext
    {
        $pack = $version === UcpProtocolVersion::V20260825 ? new Pack20260825() : new Pack20260408();
        $config = RuntimeConfig::builder('https://shop.example')->withTransport(new TransportConfig($this->transports))->build();

        return new RequestContext(Transport::Rest, new HttpRequest('GET', 'https://shop.example/ucp/v1/x'), $config, 'req-1', $version, $pack);
    }
}
