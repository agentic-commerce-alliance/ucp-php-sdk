<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Protocol;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Domain\Cart\Cart;
use Ucp\Sdk\Domain\Cart\CartCreateCommand;
use Ucp\Sdk\Domain\Cart\CartReference;
use Ucp\Sdk\Domain\Cart\CartUpdateCommand;
use Ucp\Sdk\Domain\Common\Item;
use Ucp\Sdk\Domain\Common\LineItem;
use Ucp\Sdk\Domain\Common\Total;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpCapability;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Error\ResourceNotFoundException;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Kernel\Operation\OperationCall;
use Ucp\Sdk\Kernel\Operation\OperationRegistry;
use Ucp\Sdk\Kernel\Operation\UcpOperationBus;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Kernel\ResponseEnvelopeAssembler;
use Ucp\Sdk\Module\CartModule;
use Ucp\Sdk\Protocol\ProtocolPackInterface;
use Ucp\Sdk\Protocol\SchemaDirection;
use Ucp\Sdk\Protocol\SchemaReference;
use Ucp\Sdk\Protocol\Version\Shared\AbstractCartCodec;
use Ucp\Sdk\Protocol\Version\Shared\WireInput;
use Ucp\Sdk\Provider\CartProviderInterface;
use Ucp\Sdk\Service\SchemaValidatorInterface;
use Ucp\Sdk\Tests\Support\PinnedSchema;
use Ucp\Sdk\Tests\Support\WireJson;

/**
 * Drives the cart operations end to end through the bus with spec-shaped requests, and checks the
 * not_found business outcome against the pinned error response schema of each version.
 */
#[CoversClass(CartModule::class)]
#[CoversClass(AbstractCartCodec::class)]
#[CoversClass(WireInput::class)]
final class CartBusGoldenTest extends TestCase
{
    /**
     * @return iterable<string, array{UcpProtocolVersion, string}>
     */
    public static function versions(): iterable
    {
        yield '2026-08-25' => [UcpProtocolVersion::V20260825, 'common/types/error_response.json'];
        yield '2026-04-08' => [UcpProtocolVersion::V20260408, 'shopping/types/error_response.json'];
    }

    #[Test]
    #[DataProvider('versions')]
    public function aMissingCartIsAnHttp200NotFoundEnvelopeThatSatisfiesTheErrorResponseSchema(UcpProtocolVersion $version, string $errorSchema): void
    {
        $provider = $this->createMock(CartProviderInterface::class);
        $provider->method('get')->willThrowException(ResourceNotFoundException::forResource('cart', 'cart_missing'));

        $result = $this->bus($provider)->execute(new OperationCall('get_cart', [], 'cart_missing'), $this->context($version));
        $json = json_encode($result->body, \JSON_THROW_ON_ERROR);

        self::assertSame(200, $result->httpStatus);
        self::assertSame('error', WireJson::at($result->body, 'ucp', 'status'));
        self::assertSame([], PinnedSchema::violations($version->value, $errorSchema, $json));
    }

    #[Test]
    public function aCreateRequestWithoutAnIdReachesTheProviderAsACommandAndAnswersWith201(): void
    {
        $captured = null;
        $provider = $this->createMock(CartProviderInterface::class);
        $provider->method('create')->willReturnCallback(function (CartCreateCommand $command) use (&$captured): Cart {
            $captured = $command;

            return $this->cart();
        });

        $payload = [
            'line_items' => [['item' => ['id' => 'sku_1'], 'quantity' => 2]],
            'buyer' => ['email' => 'jane@example.com', 'first_name' => 'Jane'],
            'context' => ['address_country' => 'DE', 'currency' => 'EUR', 'location' => 'Berlin'],
            'signals' => ['dev.ucp.buyer_ip' => '203.0.113.7'],
            'attribution' => ['utm_source' => 'newsletter'],
        ];

        $result = $this->bus($provider)->execute(new OperationCall('create_cart', $payload), $this->context(UcpProtocolVersion::V20260825));

        self::assertSame(201, $result->httpStatus);
        self::assertInstanceOf(CartCreateCommand::class, $captured);
        self::assertSame('sku_1', $captured->lineItems[0]->item->id);
        self::assertSame(2, $captured->lineItems[0]->quantity);
        self::assertSame('jane@example.com', $captured->buyer?->email);
        self::assertSame('Berlin', $captured->context?->location);
        self::assertSame('203.0.113.7', $captured->signals?->buyerIp());
        self::assertSame(['utm_source' => 'newsletter'], $captured->attribution?->values);
        self::assertSame([], PinnedSchema::violations('2026-08-25', 'shopping/cart.json', json_encode($result->body, \JSON_THROW_ON_ERROR)));
    }

    #[Test]
    public function anUpdateRequestOfTheOlderVersionCarriesTheIdInTheBodyAndItIsCheckedAgainstThePath(): void
    {
        $captured = null;
        $provider = $this->createMock(CartProviderInterface::class);
        $provider->method('update')->willReturnCallback(function (string $id, CartUpdateCommand $command) use (&$captured): Cart {
            $captured = [$id, $command];

            return $this->cart();
        });
        $payload = ['id' => 'cart_1', 'line_items' => [['item' => ['id' => 'sku_1'], 'quantity' => 1]]];

        $result = $this->bus($provider)->execute(new OperationCall('update_cart', $payload, 'cart_1'), $this->context(UcpProtocolVersion::V20260408));

        self::assertSame(200, $result->httpStatus);
        self::assertIsArray($captured);
        self::assertSame('cart_1', $captured[0]);
        self::assertSame('cart_1', $captured[1]->bodyId);
        self::assertSame([], PinnedSchema::violations('2026-04-08', 'shopping/cart.json', json_encode($result->body, \JSON_THROW_ON_ERROR)));
    }

    #[Test]
    public function aBodyIdThatDiffersFromThePathIdIsRefused(): void
    {
        $provider = $this->createMock(CartProviderInterface::class);
        $provider->expects(self::never())->method('update');
        $payload = ['id' => 'cart_other', 'line_items' => [['item' => ['id' => 'sku_1'], 'quantity' => 1]]];

        $this->expectException(UcpProtocolException::class);

        $this->bus($provider)->execute(new OperationCall('update_cart', $payload, 'cart_1'), $this->context(UcpProtocolVersion::V20260408));
    }

    #[Test]
    public function aCancelAndAGetRequestReachTheProviderWithThePathId(): void
    {
        $provider = $this->createMock(CartProviderInterface::class);
        $provider->expects(self::once())->method('cancel')->with(self::equalTo(new CartReference('cart_1')))->willReturn($this->cart());
        $provider->expects(self::once())->method('get')->with(self::equalTo(new CartReference('cart_1')))->willReturn($this->cart());
        $bus = $this->bus($provider);
        $context = $this->context(UcpProtocolVersion::V20260825);

        $cancelled = $bus->execute(new OperationCall('cancel_cart', [], 'cart_1'), $context);
        $fetched = $bus->execute(new OperationCall('get_cart', [], 'cart_1'), $context);

        self::assertSame('cart_1', WireJson::at($cancelled->body, 'id'));
        self::assertSame('cart_1', WireJson::at($fetched->body, 'id'));
    }

    private function cart(): Cart
    {
        return new Cart('cart_1', [new LineItem('li_1', new Item('sku_1', 'Mug', 1250), 2, [new Total('subtotal', 2500), new Total('total', 2500)])], 'EUR', [new Total('subtotal', 2500), new Total('total', 2500)]);
    }

    private function bus(CartProviderInterface $provider): UcpOperationBus
    {
        $validator = $this->createMock(SchemaValidatorInterface::class);
        $validator->method('validate')->willReturn([]);

        return new UcpOperationBus(new OperationRegistry([new CartModule($provider)]), $validator, new ResponseEnvelopeAssembler());
    }

    private function context(UcpProtocolVersion $version): RequestContext
    {
        $codec = $version === UcpProtocolVersion::V20260825 ? new \Ucp\Sdk\Protocol\Version\V20260825\CartCodec() : new \Ucp\Sdk\Protocol\Version\V20260408\CartCodec();
        $pack = $this->createMock(ProtocolPackInterface::class);
        $pack->method('version')->willReturn($version);
        $pack->method('wireDecoder')->willReturn($codec);
        $pack->method('wireEncoder')->willReturn($codec);
        $pack->method('resolveOperationSchema')->willReturnCallback(static fn (string $operation, SchemaDirection $direction): SchemaReference => new SchemaReference('x.json', $direction, $operation));
        $pack->method('mapCapabilityName')->willReturnCallback(static fn (UcpCapability $capability): string => $capability->value);

        return new RequestContext(Transport::Rest, new HttpRequest('POST', 'https://shop.example/ucp/v1/carts'), RuntimeConfig::builder('https://shop.example')->build(), 'req-1', null, $pack);
    }
}
