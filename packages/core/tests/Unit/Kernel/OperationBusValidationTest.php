<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Kernel;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Event\VersionNegotiationObservedEvent;
use Ucp\Sdk\Kernel\Operation\CapabilityModuleInterface;
use Ucp\Sdk\Kernel\Operation\OperationCall;
use Ucp\Sdk\Kernel\Operation\OperationDefinition;
use Ucp\Sdk\Kernel\Operation\OperationRegistry;
use Ucp\Sdk\Kernel\Operation\OperationResult;
use Ucp\Sdk\Kernel\Operation\UcpOperationBus;
use Ucp\Sdk\Kernel\Pipeline\PlatformVersionGuard;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Kernel\ResponseEnvelopeAssembler;
use Ucp\Sdk\Protocol\ProtocolPackInterface;
use Ucp\Sdk\Protocol\SchemaDirection;
use Ucp\Sdk\Protocol\SchemaReference;
use Ucp\Sdk\Protocol\WireDecoderInterface;
use Ucp\Sdk\Service\EventDispatcherInterface;
use Ucp\Sdk\Service\SchemaValidatorInterface;
use Ucp\Sdk\Service\SchemaViolation;
use Ucp\Sdk\Tests\Support\WireJson;

#[CoversClass(UcpOperationBus::class)]
#[CoversClass(PlatformVersionGuard::class)]
#[CoversClass(ResponseEnvelopeAssembler::class)]
#[CoversClass(SchemaViolation::class)]
#[CoversClass(OperationCall::class)]
#[CoversClass(OperationResult::class)]
final class OperationBusValidationTest extends TestCase
{
    private ProtocolPackInterface $pack;

    private RequestContext $context;

    protected function setUp(): void
    {
        $this->pack = $this->createMock(ProtocolPackInterface::class);
        $this->pack->method('version')->willReturn(UcpProtocolVersion::V20260825);
        $decoder = $this->createMock(WireDecoderInterface::class);
        $decoder->method('supports')->willReturn(false);
        $this->pack->method('wireDecoder')->willReturn($decoder);
        $this->pack->method('resolveOperationSchema')->willReturnCallback(static fn (string $operation, SchemaDirection $direction): SchemaReference => new SchemaReference('x.json', $direction, $operation));

        $this->context = new RequestContext(Transport::Rest, new HttpRequest('POST', 'https://shop.example/ucp/v1/x'), RuntimeConfig::builder('https://shop.example')->build(), 'req-1', null, $this->pack);
    }

    #[Test]
    public function itRefusesARequestThatViolatesItsSchemaWith422AndThePathsOfTheViolations(): void
    {
        $validator = $this->createMock(SchemaValidatorInterface::class);
        $validator->method('validate')->willReturn([new SchemaViolation('$.line_items', 'is required')]);

        try {
            $this->bus($validator)->execute(new OperationCall('create_x', []), $this->context);
            self::fail('Expected a protocol exception.');
        } catch (UcpProtocolException $exception) {
            self::assertSame(ProtocolErrorCode::InvalidRequest, $exception->errorCode);
            self::assertSame([['path' => '$.line_items', 'content' => 'is required']], $exception->details);
        }
    }

    #[Test]
    public function itValidatesTheWirePayloadWhenTheTransportKeptOne(): void
    {
        $validated = [];
        $validator = $this->createMock(SchemaValidatorInterface::class);
        $validator->method('validate')->willReturnCallback(static function (UcpProtocolVersion $version, SchemaReference $schema, mixed $payload) use (&$validated): array {
            $validated[$schema->direction->name] = $payload;

            return [];
        });
        $wirePayload = (object) ['buyer' => new \stdClass()];

        $this->bus($validator)->execute(new OperationCall('create_x', ['buyer' => []], null, [], $wirePayload), $this->context);

        self::assertSame($wirePayload, $validated['Request']);
    }

    #[Test]
    public function itTreatsAResponseThatViolatesItsSchemaAsAnInternalError(): void
    {
        $validator = $this->createMock(SchemaValidatorInterface::class);
        $validator->method('validate')->willReturnCallback(static fn (UcpProtocolVersion $version, SchemaReference $schema): array => $schema->direction === SchemaDirection::Response ? [new SchemaViolation('$.id', 'wrong')] : []);

        $this->expectExceptionObject(new UcpProtocolException(ProtocolErrorCode::InternalError, 'Response for "create_x" violates its schema.', null, null, [['path' => '$.id', 'content' => 'wrong']]));

        $this->bus($validator)->execute(new OperationCall('create_x', []), $this->context);
    }

    #[Test]
    public function itRefusesAnOperationWhoseCapabilityIsNotEnabled(): void
    {
        $config = RuntimeConfig::builder('https://shop.example')->withProtocol(new \Ucp\Sdk\Config\ProtocolConfig('https://shop.example', enabledCapabilities: ['other.capability']))->build();
        $context = new RequestContext(Transport::Rest, $this->context->request, $config, 'req-1', null, $this->pack);

        try {
            $this->bus($this->createMock(SchemaValidatorInterface::class))->execute(new OperationCall('create_x', []), $context);
            self::fail('Expected a protocol exception.');
        } catch (UcpProtocolException $exception) {
            self::assertSame(ProtocolErrorCode::EndpointNotFound, $exception->errorCode);
        }
    }

    #[Test]
    public function itEmitsAnEmptyPaymentHandlersObjectOnOperationsThatCarryThem(): void
    {
        $registry = new OperationRegistry([$this->module(new OperationDefinition('create_x', 'cap.x', 'POST', '/x', carriesPaymentHandlers: true))]);
        $bus = new UcpOperationBus($registry, $this->createMock(SchemaValidatorInterface::class), new ResponseEnvelopeAssembler());

        $result = $bus->execute(new OperationCall('create_x', []), $this->context);

        self::assertSame('{}', json_encode(WireJson::at($result->body, 'ucp', 'payment_handlers')));
    }

    #[Test]
    public function itAcceptsAPlatformVersionEqualToTheRouteVersionAndReportsIt(): void
    {
        $events = [];
        $dispatcher = $this->createMock(EventDispatcherInterface::class);
        $dispatcher->method('dispatch')->willReturnCallback(static function (object $event) use (&$events): object {
            $events[] = $event;

            return $event;
        });

        (new PlatformVersionGuard($dispatcher))->assertPlatformVersion($this->context, '2026-08-25');

        self::assertCount(1, $events);
        self::assertInstanceOf(VersionNegotiationObservedEvent::class, $events[0]);
        self::assertSame('accepted', $events[0]->outcome->value);
    }

    #[Test]
    public function itRefusesAPlatformVersionTheRouteDoesNotServeWith422(): void
    {
        $dispatcher = $this->createMock(EventDispatcherInterface::class);
        $dispatcher->method('dispatch')->willReturnArgument(0);

        try {
            (new PlatformVersionGuard($dispatcher))->assertPlatformVersion($this->context, '2026-04-08');
            self::fail('Expected a protocol exception.');
        } catch (UcpProtocolException $exception) {
            self::assertSame(ProtocolErrorCode::VersionUnsupported, $exception->errorCode);
        }
    }

    private function bus(SchemaValidatorInterface $validator): UcpOperationBus
    {
        $definition = new OperationDefinition('create_x', 'cap.x', 'POST', '/x', requestSchema: 'create_x.request', responseSchema: 'create_x.response');

        return new UcpOperationBus(new OperationRegistry([$this->module($definition)]), $validator, new ResponseEnvelopeAssembler());
    }

    private function module(OperationDefinition $definition): CapabilityModuleInterface
    {
        $module = $this->createMock(CapabilityModuleInterface::class);
        $module->method('capabilities')->willReturn([]);
        $module->method('operations')->willReturn([$definition]);
        $module->method('execute')->willReturn(['id' => 'x1']);

        return $module;
    }
}
