<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Kernel;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Domain\Checkout\AvailablePaymentInstrument;
use Ucp\Sdk\Domain\Checkout\PaymentHandlerDescriptor;
use Ucp\Sdk\Domain\Common\JsonObject;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Kernel\Operation\OperationDefinition;
use Ucp\Sdk\Kernel\PaymentHandlerSourceInterface;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Kernel\ResponseEnvelopeAssembler;
use Ucp\Sdk\Kernel\ResponseSealerInterface;
use Ucp\Sdk\Protocol\ProtocolPackInterface;
use Ucp\Sdk\Provider\PaymentHandlerCatalog;
use Ucp\Sdk\Provider\PaymentHandlerInterface;
use Ucp\Sdk\Tests\Support\WireJson;

/**
 * `ucp.payment_handlers` on checkout responses (#270): where the map comes from, and the sealer hook
 * that lets a module sign the assembled response.
 */
#[CoversClass(ResponseEnvelopeAssembler::class)]
#[CoversClass(PaymentHandlerCatalog::class)]
#[CoversClass(PaymentHandlerDescriptor::class)]
final class ResponseEnvelopePaymentHandlersTest extends TestCase
{
    private RequestContext $context;

    private OperationDefinition $checkout;

    protected function setUp(): void
    {
        $pack = $this->createMock(ProtocolPackInterface::class);
        $pack->method('version')->willReturn(UcpProtocolVersion::V20260825);
        $this->context = (new RequestContext(Transport::Rest, new HttpRequest('GET', 'https://shop.example/ucp/v1/checkout-sessions/c1'), RuntimeConfig::builder('https://shop.example')->build(), 'req-1', null, $pack))
            ->withAttribute(RequestContext::ATTR_NEGOTIATED_CAPABILITIES, ['dev.ucp.shopping.checkout' => [['version' => '2026-08-25']]]);
        $this->checkout = new OperationDefinition('get_checkout', 'dev.ucp.shopping.checkout', 'GET', '/checkout-sessions/{id}', carriesPaymentHandlers: true);
    }

    #[Test]
    public function itListsTheHandlersACatalogOffersOnACheckoutResponse(): void
    {
        $catalog = new PaymentHandlerCatalog([
            $this->handler(new PaymentHandlerDescriptor('com.example.card', 'card-1', '2026-08-25', 'https://example.com/spec', null, ['environment' => 'live'], [new AvailablePaymentInstrument('card', ['properties' => ['brand' => ['enum' => ['visa', 'mastercard']]]]), new AvailablePaymentInstrument('network_token')])),
            $this->handler(new PaymentHandlerDescriptor('com.example.card', 'card-2', '2026-08-25')),
            $this->handler(new PaymentHandlerDescriptor('com.example.wallet', 'wallet-1', '2026-08-25')),
            $this->handler(null),
        ]);

        $envelope = (new ResponseEnvelopeAssembler($catalog))->assemble($this->checkout, ['id' => 'c1'], $this->context);

        self::assertEquals(
            [
                'com.example.card' => [
                    ['id' => 'card-1', 'version' => '2026-08-25', 'spec' => 'https://example.com/spec', 'config' => ['environment' => 'live'], 'available_instruments' => [['type' => 'card', 'constraints' => ['properties' => ['brand' => ['enum' => ['visa', 'mastercard']]]]], ['type' => 'network_token']]],
                    ['id' => 'card-2', 'version' => '2026-08-25'],
                ],
                'com.example.wallet' => [['id' => 'wallet-1', 'version' => '2026-08-25']],
            ],
            json_decode(json_encode(WireJson::at($envelope, 'ucp', 'payment_handlers'), JSON_THROW_ON_ERROR), true),
        );
    }

    #[Test]
    public function itPrefersTheHandlersAStageAlreadyPutOnTheContext(): void
    {
        $source = $this->createMock(PaymentHandlerSourceInterface::class);
        $source->expects(self::never())->method('handlersFor');
        $context = $this->context->withAttribute(RequestContext::ATTR_PAYMENT_HANDLERS, new JsonObject(['from.stage' => [['id' => 'h', 'version' => '2026-08-25']]]));

        $envelope = (new ResponseEnvelopeAssembler($source))->assemble($this->checkout, [], $context);

        self::assertSame('{"from.stage":[{"id":"h","version":"2026-08-25"}]}', json_encode(WireJson::at($envelope, 'ucp', 'payment_handlers')));
    }

    #[Test]
    public function itEmitsAnEmptyObjectWhenNoHandlerIsOffered(): void
    {
        $envelope = (new ResponseEnvelopeAssembler(new PaymentHandlerCatalog([])))->assemble($this->checkout, [], $this->context);

        self::assertSame('{}', json_encode(WireJson::at($envelope, 'ucp', 'payment_handlers')));
    }

    #[Test]
    public function itOmitsHandlersOnOperationsThatDoNotCarryThem(): void
    {
        $operation = new OperationDefinition('get_cart', 'dev.ucp.shopping.cart', 'GET', '/carts/{id}');

        $envelope = (new ResponseEnvelopeAssembler(new PaymentHandlerCatalog([$this->handler(new PaymentHandlerDescriptor('a', 'b', '1'))])))->assemble($operation, [], $this->context);

        self::assertFalse(WireJson::has($envelope, 'ucp', 'payment_handlers'));
    }

    #[Test]
    public function itRunsEverySealerOnTheAssembledEnvelopeInOrder(): void
    {
        $first = $this->createMock(ResponseSealerInterface::class);
        $first->expects(self::once())->method('seal')->with($this->checkout, self::callback(static fn (array $envelope): bool => isset($envelope['ucp'], $envelope['id']) && ! isset($envelope['sealed'])), $this->context)->willReturnCallback(static fn (OperationDefinition $operation, array $envelope): array => $envelope + ['sealed' => ['first']]);
        $second = $this->createMock(ResponseSealerInterface::class);
        $second->expects(self::once())->method('seal')->with($this->checkout, self::callback(static fn (array $envelope): bool => ($envelope['sealed'] ?? null) === ['first']), $this->context)->willReturnCallback(static function (OperationDefinition $operation, array $envelope): array {
            $sealed = is_array($envelope['sealed'] ?? null) ? $envelope['sealed'] : [];
            $sealed[] = 'second';
            $envelope['sealed'] = $sealed;

            return $envelope;
        });

        $envelope = (new ResponseEnvelopeAssembler(null, [$first, $second]))->assemble($this->checkout, ['id' => 'c1'], $this->context);

        self::assertSame(['first', 'second'], $envelope['sealed']);
    }

    private function handler(?PaymentHandlerDescriptor $descriptor): PaymentHandlerInterface
    {
        $handler = $this->createMock(PaymentHandlerInterface::class);
        $handler->method('descriptor')->willReturn($descriptor);

        return $handler;
    }
}
