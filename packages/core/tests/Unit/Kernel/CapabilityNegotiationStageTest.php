<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Kernel;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Domain\Common\JsonObject;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Domain\Http\HttpResponse;
use Ucp\Sdk\Domain\Http\TransportResponse;
use Ucp\Sdk\Domain\Negotiation\NegotiatedCapability;
use Ucp\Sdk\Domain\Negotiation\NegotiationResult;
use Ucp\Sdk\Domain\Profile\BusinessProfile;
use Ucp\Sdk\Domain\Profile\PlatformProfile;
use Ucp\Sdk\Domain\Profile\ProfileEntity;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpCapability;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Internal\Profile\DefaultProfileBuilder;
use Ucp\Sdk\Kernel\Operation\CapabilityModuleInterface;
use Ucp\Sdk\Kernel\Operation\OperationCall;
use Ucp\Sdk\Kernel\Operation\OperationDefinition;
use Ucp\Sdk\Kernel\Operation\OperationRegistry;
use Ucp\Sdk\Kernel\Operation\TransportBindingInterface;
use Ucp\Sdk\Kernel\Operation\UcpOperationBus;
use Ucp\Sdk\Kernel\Pipeline\CapabilityNegotiationStage;
use Ucp\Sdk\Kernel\Pipeline\OperationDispatchStage;
use Ucp\Sdk\Kernel\Pipeline\StageOrder;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Kernel\ResponseEnvelopeAssembler;
use Ucp\Sdk\Protocol\ProtocolPackInterface;
use Ucp\Sdk\Provider\PaymentHandlerInterface;
use Ucp\Sdk\Service\CapabilityNegotiatorInterface;
use Ucp\Sdk\Service\ProfileBuilderInterface;
use Ucp\Sdk\Service\SchemaValidatorInterface;

#[CoversClass(CapabilityNegotiationStage::class)]
#[CoversClass(StageOrder::class)]
final class CapabilityNegotiationStageTest extends TestCase
{
    private const CHECKOUT = 'dev.ucp.shopping.checkout';

    private ProfileBuilderInterface $profiles;

    /** @var CapabilityNegotiatorInterface&MockObject */
    private CapabilityNegotiatorInterface $negotiator;

    private CapabilityNegotiationStage $stage;

    private RequestContext $context;

    private OperationCall $call;

    private OperationRegistry $registry;

    private OperationDispatchStage $dispatch;

    protected function setUp(): void
    {
        $this->profiles = $this->createMock(ProfileBuilderInterface::class);
        $this->profiles->method('build')->willReturn(new BusinessProfile('2026-08-25'));
        $this->negotiator = $this->createMock(CapabilityNegotiatorInterface::class);

        $module = $this->createMock(CapabilityModuleInterface::class);
        $module->method('capabilities')->willReturn([]);
        $module->method('operations')->willReturn([new OperationDefinition('create_checkout', self::CHECKOUT, 'POST', '/checkout-sessions')]);
        $this->registry = new OperationRegistry([$module]);

        $this->call = new OperationCall('create_checkout');
        $binding = $this->createMock(TransportBindingInterface::class);
        $binding->method('transport')->willReturn(Transport::Rest);
        $binding->method('resolve')->willReturnCallback(fn (): OperationCall => $this->call);

        $this->dispatch = new OperationDispatchStage(new UcpOperationBus($this->registry, $this->createMock(SchemaValidatorInterface::class), new ResponseEnvelopeAssembler()), [$binding]);
        $this->stage = new CapabilityNegotiationStage($this->profiles, $this->negotiator, $this->dispatch, $this->registry);

        $pack = $this->createMock(ProtocolPackInterface::class);
        $pack->method('version')->willReturn(UcpProtocolVersion::V20260825);
        $pack->method('mapCapabilityName')->willReturnCallback(static fn (UcpCapability $capability): string => $capability->value);

        $this->context = (new RequestContext(
            Transport::Rest,
            new HttpRequest('POST', 'https://shop.example/ucp/checkout-sessions'),
            RuntimeConfig::builder('https://shop.example')->build(),
            'req-1',
            null,
            $pack,
        ))->withAttribute(RequestContext::ATTR_PLATFORM_PROFILE, new PlatformProfile('https://agent.example/p', '2026-08-25'));
    }

    #[Test]
    public function itRunsJustBeforeDispatch(): void
    {
        self::assertSame(StageOrder::NEGOTIATION, $this->stage->order());
        self::assertLessThan(StageOrder::DISPATCH, $this->stage->order());
    }

    #[Test]
    public function aSharedRootCapabilityPassesTheNegotiatedVersionsButNotTheIntersectedHandlersToTheResponse(): void
    {
        $handler = new ProfileEntity('com.example.pay', '2026-08-25', 'pay_1', 'https://example.com/spec', 'https://example.com/schema.json');
        $entity = new ProfileEntity(self::CHECKOUT, '2026-08-25');
        $this->negotiator->method('negotiate')->willReturn(new NegotiationResult('2026-08-25', [self::CHECKOUT => new NegotiatedCapability(self::CHECKOUT, '2026-08-25', $entity)], ['com.example.pay' => [$handler]]));

        $seen = null;
        $this->stage->process($this->context, function (RequestContext $context) use (&$seen): TransportResponse {
            $seen = $context;

            return new TransportResponse(Transport::Rest, new HttpResponse(200));
        });

        self::assertInstanceOf(RequestContext::class, $seen);
        $capabilities = $seen->attribute(RequestContext::ATTR_NEGOTIATED_CAPABILITIES);
        $handlers = $seen->attribute(RequestContext::ATTR_PAYMENT_HANDLERS);
        self::assertInstanceOf(JsonObject::class, $capabilities);
        self::assertSame('{"dev.ucp.shopping.checkout":[{"version":"2026-08-25"}]}', json_encode($capabilities));
        self::assertNull($handlers, 'the envelope assembler resolves the handlers for this request');
    }

    #[Test]
    public function anOperationWhoseCapabilityDidNotSurviveIsCapabilitiesIncompatible(): void
    {
        $this->negotiator->method('negotiate')->willReturn(new NegotiationResult('2026-08-25'));

        try {
            $this->stage->process($this->context, static fn (): TransportResponse => new TransportResponse(Transport::Rest, new HttpResponse(200)));
            self::fail('Expected a protocol exception.');
        } catch (UcpProtocolException $exception) {
            self::assertSame(ProtocolErrorCode::CapabilitiesIncompatible, $exception->errorCode);
            self::assertStringContainsString(self::CHECKOUT, $exception->getMessage());
        }
    }

    #[Test]
    public function aRequestThatNamesNoKnownOperationIsEndpointNotFoundBeforeNegotiation(): void
    {
        $this->call = new OperationCall('unknown_operation');
        $this->negotiator->expects(self::never())->method('negotiate');

        try {
            $this->stage->process($this->context, static fn (): TransportResponse => new TransportResponse(Transport::Rest, new HttpResponse(200)));
            self::fail('Expected endpoint_not_found.');
        } catch (UcpProtocolException $e) {
            self::assertSame(ProtocolErrorCode::EndpointNotFound, $e->errorCode);
        }
    }

    #[Test]
    public function negotiatingWithoutAPlatformProfileIsAProgrammingError(): void
    {
        $context = new RequestContext(Transport::Rest, $this->context->request, $this->context->config, 'req-1', null, $this->context->pack);

        $this->expectException(\LogicException::class);
        $this->stage->process($context, static fn (): TransportResponse => new TransportResponse(Transport::Rest, new HttpResponse(200)));
    }

    #[Test]
    public function withTheDefaultBuilderNegotiationAsksNoPaymentHandler(): void
    {
        $handler = $this->createMock(PaymentHandlerInterface::class);
        $handler->expects(self::never())->method('descriptor');
        $stage = new CapabilityNegotiationStage(new DefaultProfileBuilder($this->registry, [$handler]), $this->negotiator, $this->dispatch, $this->registry);
        $business = null;
        $this->negotiator->method('negotiate')->willReturnCallback(static function (BusinessProfile $profile) use (&$business): NegotiationResult {
            $business = $profile;

            return new NegotiationResult('2026-08-25', [self::CHECKOUT => new NegotiatedCapability(self::CHECKOUT, '2026-08-25', new ProfileEntity(self::CHECKOUT, '2026-08-25'))]);
        });

        $stage->process($this->context, static fn (): TransportResponse => new TransportResponse(Transport::Rest, new HttpResponse(200)));

        self::assertInstanceOf(BusinessProfile::class, $business);
        self::assertSame([self::CHECKOUT], array_keys($business->capabilities));
    }

    #[Test]
    public function aHostBuilderIsAskedForItsWholeProfile(): void
    {
        $profiles = $this->createMock(ProfileBuilderInterface::class);
        $profiles->expects(self::once())->method('build')->willReturn(new BusinessProfile('2026-08-25'));
        $stage = new CapabilityNegotiationStage($profiles, $this->negotiator, $this->dispatch, $this->registry);
        $this->negotiator->method('negotiate')->willReturn(new NegotiationResult('2026-08-25', [self::CHECKOUT => new NegotiatedCapability(self::CHECKOUT, '2026-08-25', new ProfileEntity(self::CHECKOUT, '2026-08-25'))]));

        $stage->process($this->context, static fn (): TransportResponse => new TransportResponse(Transport::Rest, new HttpResponse(200)));
    }
}
