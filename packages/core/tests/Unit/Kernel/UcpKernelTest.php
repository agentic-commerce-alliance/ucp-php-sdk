<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Kernel;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Config\SecurityConfig;
use Ucp\Sdk\Config\TransportConfig;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Domain\Http\TransportRequest;
use Ucp\Sdk\Domain\Http\TransportResponse;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpCapability;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Error\BusinessOutcomeException;
use Ucp\Sdk\Error\JsonRpcErrorRenderer;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\ResourceNotFoundException;
use Ucp\Sdk\Error\RestErrorRenderer;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Event\VersionNegotiationObservedEvent;
use Ucp\Sdk\Kernel\Operation\CapabilityModuleInterface;
use Ucp\Sdk\Kernel\Operation\OperationCall;
use Ucp\Sdk\Kernel\Operation\OperationDefinition;
use Ucp\Sdk\Kernel\Operation\OperationRegistry;
use Ucp\Sdk\Kernel\Operation\OperationResult;
use Ucp\Sdk\Kernel\Operation\RestTransportBinding;
use Ucp\Sdk\Kernel\Operation\UcpOperationBus;
use Ucp\Sdk\Kernel\Pipeline\BodySizeLimitStage;
use Ucp\Sdk\Kernel\Pipeline\OperationDispatchStage;
use Ucp\Sdk\Kernel\Pipeline\PipelineStageInterface;
use Ucp\Sdk\Kernel\Pipeline\ProtocolVersionStage;
use Ucp\Sdk\Kernel\Pipeline\StageOrder;
use Ucp\Sdk\Kernel\Pipeline\TransportAvailabilityStage;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Kernel\ResponseEnvelopeAssembler;
use Ucp\Sdk\Kernel\UcpKernel;
use Ucp\Sdk\Protocol\ProfileWireCodecInterface;
use Ucp\Sdk\Protocol\ProtocolPackInterface;
use Ucp\Sdk\Protocol\ProtocolPackRegistry;
use Ucp\Sdk\Protocol\ProtocolSpecMetadata;
use Ucp\Sdk\Protocol\WireDecoderInterface;
use Ucp\Sdk\Protocol\WireEncoderInterface;
use Ucp\Sdk\Service\DiagnosticLoggerInterface;
use Ucp\Sdk\Service\EventDispatcherInterface;
use Ucp\Sdk\Service\PublicRequestUriResolverInterface;
use Ucp\Sdk\Service\RuntimeConfigResolverInterface;
use Ucp\Sdk\Service\SchemaValidatorInterface;
use Ucp\Sdk\Tests\Support\WireJson;

#[CoversClass(UcpKernel::class)]
#[CoversClass(UcpOperationBus::class)]
#[CoversClass(OperationDispatchStage::class)]
#[CoversClass(RestTransportBinding::class)]
#[CoversClass(TransportAvailabilityStage::class)]
#[CoversClass(BodySizeLimitStage::class)]
#[CoversClass(ProtocolVersionStage::class)]
#[CoversClass(ResponseEnvelopeAssembler::class)]
#[CoversClass(RequestContext::class)]
#[CoversClass(OperationCall::class)]
#[CoversClass(OperationResult::class)]
#[CoversClass(OperationDefinition::class)]
#[CoversClass(StageOrder::class)]
#[CoversClass(ResourceNotFoundException::class)]
final class UcpKernelTest extends TestCase
{
    private const BASE = 'https://shop.example';

    private RuntimeConfig $config;

    /** @var list<object> */
    private array $events = [];

    /** @var list<PipelineStageInterface> */
    private array $extraStages = [];

    private DiagnosticLoggerInterface&MockObject $logger;

    private bool $encoderSupportsObjects = false;

    private ?\Throwable $uriFailure = null;

    private bool $withDefaultStages = true;

    protected function setUp(): void
    {
        $this->config = RuntimeConfig::builder(self::BASE)->build();
        $this->events = [];
        $this->extraStages = [];
        $this->logger = $this->createMock(DiagnosticLoggerInterface::class);
        $this->encoderSupportsObjects = false;
        $this->uriFailure = null;
        $this->withDefaultStages = true;
    }

    #[Test]
    public function itDispatchesACustomCapabilityModuleWithoutAnyKernelChange(): void
    {
        $response = $this->handle('POST', '/ucp/v1/gift-wraps', '{"note":"Happy birthday"}');
        $body = WireJson::object($response->response->body);

        self::assertSame(201, $response->response->statusCode);
        self::assertSame('Happy birthday', WireJson::at($body, 'note'));
        self::assertSame('2026-08-25', WireJson::at($body, 'ucp', 'version'));
        self::assertSame([['version' => '2026-08-25']], WireJson::at($body, 'ucp', 'capabilities', 'com.example.gift_wrap'));
        self::assertFalse(WireJson::has($body, 'ucp', 'status'));
    }

    #[Test]
    public function itAnswersAMissingResourceWithHttp200AndAnErrorStatusInTheEnvelope(): void
    {
        $response = $this->handle('GET', '/ucp/v1/gift-wraps/missing');
        $body = WireJson::object($response->response->body);

        self::assertSame(200, $response->response->statusCode);
        self::assertSame('error', WireJson::at($body, 'ucp', 'status'));
        self::assertSame('not_found', WireJson::at($body, 'messages', 0, 'code'));
        self::assertSame('error', WireJson::at($body, 'messages', 0, 'type'));
        self::assertSame('unrecoverable', WireJson::at($body, 'messages', 0, 'severity'));
    }

    #[Test]
    public function itAnswersABusinessRuleRefusalWithItsCapabilityDefinedCodeAtHttp200(): void
    {
        $response = $this->handle('POST', '/ucp/v1/gift-wraps', '{"note":"refuse"}');
        $body = WireJson::object($response->response->body);

        self::assertSame(200, $response->response->statusCode);
        self::assertSame('error', WireJson::at($body, 'ucp', 'status'));
        self::assertSame('wrap_unavailable', WireJson::at($body, 'messages', 0, 'code'));
        self::assertSame('recoverable', WireJson::at($body, 'messages', 0, 'severity'));
        self::assertSame('$.note', WireJson::at($body, 'messages', 0, 'path'));
    }

    #[Test]
    public function itAnswers404WhenTheRestTransportIsDisabled(): void
    {
        $this->config = RuntimeConfig::builder(self::BASE)->withTransport(new TransportConfig([Transport::A2a]))->build();

        $response = $this->handle('POST', '/ucp/v1/gift-wraps', '{"note":"x"}');
        $body = WireJson::object($response->response->body);

        self::assertSame(404, $response->response->statusCode);
        self::assertSame('endpoint_not_found', WireJson::at($body, 'code'));
    }

    #[Test]
    public function itAnswers404ForARouteNoModuleDeclares(): void
    {
        $response = $this->handle('GET', '/ucp/v1/nothing-here');

        self::assertSame(404, $response->response->statusCode);
    }

    #[Test]
    public function itRefusesABodyOverTheConfiguredLimitWith413(): void
    {
        $this->config = RuntimeConfig::builder(self::BASE)->withSecurity(new SecurityConfig(maxRequestBodyBytes: 10))->build();

        $response = $this->handle('POST', '/ucp/v1/gift-wraps', '{"note":"far too long for ten bytes"}');

        self::assertSame(413, $response->response->statusCode);
        self::assertSame('payload_too_large', WireJson::at(WireJson::object($response->response->body), 'code'));
    }

    #[Test]
    public function itRefusesADeclaredContentLengthOverTheLimitWithoutReadingTheBody(): void
    {
        $this->config = RuntimeConfig::builder(self::BASE)->withSecurity(new SecurityConfig(maxRequestBodyBytes: 10))->build();

        $response = $this->handle('POST', '/ucp/v1/gift-wraps', '{}', ['Content-Length' => '999999']);

        self::assertSame(413, $response->response->statusCode);
    }

    #[Test]
    public function itIgnoresADeclaredContentLengthThatIsNotAPlainNumber(): void
    {
        $this->config = RuntimeConfig::builder(self::BASE)->withSecurity(new SecurityConfig(maxRequestBodyBytes: 10))->build();

        // (int) '999999abc' is 999999: only the digit check keeps this small body from a 413.
        $response = $this->handle('POST', '/ucp/v1/gift-wraps', '{}', ['Content-Length' => '999999abc']);

        self::assertNotSame(413, $response->response->statusCode);
    }

    #[Test]
    public function itAnswers404ForARouteVersionTheConfigurationDoesNotServeAndReportsTheRejection(): void
    {
        $response = $this->handle('GET', '/ucp/2026-04-08/v1/gift-wraps/1', routeVersion: UcpProtocolVersion::V20260408);

        self::assertSame(404, $response->response->statusCode);
        self::assertCount(1, $this->events);
        self::assertInstanceOf(VersionNegotiationObservedEvent::class, $this->events[0]);
        self::assertSame('2026-04-08', $this->events[0]->requestedVersion);
    }

    #[Test]
    public function itRendersAnUnexpectedFailureAsAnInternalErrorAndLogsTheCause(): void
    {
        $this->extraStages[] = $this->stage(750, static fn (RequestContext $context, $next): never => throw new \RuntimeException('database exploded'));
        $this->logger->expects(self::once())->method('log')->with('error');

        $response = $this->handle('GET', '/ucp/v1/gift-wraps/1');

        self::assertSame(500, $response->response->statusCode);
        self::assertStringNotContainsString('database exploded', $response->response->body);
    }

    #[Test]
    public function itRendersA2aFailuresAsJsonRpcErrors(): void
    {
        $this->config = RuntimeConfig::builder(self::BASE)->withTransport(new TransportConfig([Transport::Rest]))->build();

        $response = $this->handle('POST', '/a2a', '{}', transport: Transport::A2a);
        $body = WireJson::object($response->response->body);

        self::assertSame('2.0', WireJson::at($body, 'jsonrpc'));
        self::assertNull(WireJson::at($body, 'id'));
        self::assertSame(-32601, WireJson::at($body, 'error', 'code'));
    }

    #[Test]
    public function itRendersABusinessOutcomeThrownByAStageAsAJsonRpcResultOnA2a(): void
    {
        $this->config = RuntimeConfig::builder(self::BASE)->withTransport(new TransportConfig([Transport::A2a]))->build();
        $this->extraStages[] = $this->stage(150, static fn (RequestContext $context, $next): never => throw new ResourceNotFoundException(ProtocolErrorCode::NotFound, 'gone'));

        $response = $this->handle('POST', '/a2a', '{}', transport: Transport::A2a);
        $body = WireJson::object($response->response->body);

        self::assertSame(200, $response->response->statusCode);
        self::assertArrayNotHasKey('error', $body);
        self::assertSame('not_found', WireJson::at($body, 'result', 'structuredContent', 'messages', 0, 'code'));
    }

    #[Test]
    public function itLetsAnOuterStageSeeTheRenderedErrorOfADeeperStage(): void
    {
        $seen = null;
        $this->extraStages[] = $this->stage(50, static function (RequestContext $context, $next) use (&$seen): TransportResponse {
            $response = $next($context);
            $seen = $response->response->statusCode;

            return $response;
        });

        $this->handle('GET', '/ucp/v1/nothing-here');

        self::assertSame(404, $seen);
    }

    #[Test]
    public function itRunsStagesInTheirDeclaredOrderRegardlessOfRegistrationOrder(): void
    {
        $trail = [];
        $this->extraStages[] = $this->stage(250, static function (RequestContext $context, $next) use (&$trail): TransportResponse {
            $trail[] = 'second';

            return $next($context);
        });
        $this->extraStages[] = $this->stage(150, static function (RequestContext $context, $next) use (&$trail): TransportResponse {
            $trail[] = 'first';

            return $next($context);
        });

        $this->handle('GET', '/ucp/v1/gift-wraps/1');

        self::assertSame(['first', 'second'], $trail);
    }

    #[Test]
    public function itExposesStageAttributesToTheEnvelopeAssembler(): void
    {
        $this->extraStages[] = $this->stage(750, static fn (RequestContext $context, $next): TransportResponse => $next($context->withAttribute(RequestContext::ATTR_NEGOTIATED_CAPABILITIES, ['negotiated.cap' => [['version' => '2026-08-25']]])));

        $body = WireJson::object($this->handle('GET', '/ucp/v1/gift-wraps/1')->response->body);

        self::assertSame(['negotiated.cap' => [['version' => '2026-08-25']]], WireJson::at($body, 'ucp', 'capabilities'));
    }

    #[Test]
    public function itAnswers404ForAPathOutsideTheUcpPrefix(): void
    {
        $response = $this->handle('GET', '/other/gift-wraps/1');

        self::assertSame(404, $response->response->statusCode);
        self::assertSame('endpoint_not_found', WireJson::at(WireJson::object($response->response->body), 'code'));
    }

    #[Test]
    public function itAnswersAMalformedJsonBodyWithParseError(): void
    {
        $response = $this->handle('POST', '/ucp/v1/gift-wraps', '{"note":');
        $body = WireJson::object($response->response->body);

        self::assertSame(400, $response->response->statusCode);
        self::assertSame('parse_error', WireJson::at($body, 'code'));
    }

    #[Test]
    public function itRefusesABodyThatIsAJsonListInsteadOfAnObject(): void
    {
        $response = $this->handle('POST', '/ucp/v1/gift-wraps', '["a","b"]');
        $body = WireJson::object($response->response->body);

        self::assertSame(422, $response->response->statusCode);
        self::assertSame('invalid_request', WireJson::at($body, 'code'));
        self::assertSame('The request body must be a JSON object.', WireJson::at($body, 'content'));
    }

    #[Test]
    public function itRefusesAnEmptyJsonListBody(): void
    {
        $response = $this->handle('POST', '/ucp/v1/gift-wraps', '[]');

        self::assertSame(422, $response->response->statusCode);
        self::assertSame('The request body must be a JSON object.', WireJson::at(WireJson::object($response->response->body), 'content'));
    }

    #[Test]
    public function itRefusesABodyThatIsAJsonScalar(): void
    {
        $response = $this->handle('POST', '/ucp/v1/gift-wraps', '"text"');

        self::assertSame(422, $response->response->statusCode);
    }

    #[Test]
    public function itTreatsABlankBodyAsAnEmptyPayload(): void
    {
        $response = $this->handle('POST', '/ucp/v1/gift-wraps', "  \n");

        self::assertSame(201, $response->response->statusCode);
        self::assertSame('', WireJson::at(WireJson::object($response->response->body), 'note'));
    }

    #[Test]
    public function itEncodesAnObjectResultThroughTheProtocolPackEncoder(): void
    {
        $this->encoderSupportsObjects = true;

        $body = WireJson::object($this->handle('POST', '/ucp/v1/gift-wraps/object', '{}')->response->body);

        self::assertSame('encoded', WireJson::at($body, 'note'));
        self::assertSame('2026-08-25', WireJson::at($body, 'ucp', 'version'));
    }

    #[Test]
    public function itFailsWithAnInternalErrorWhenAnObjectResultHasNoEncoder(): void
    {
        $this->logger->expects(self::once())->method('log')->with('error');

        $response = $this->handle('POST', '/ucp/v1/gift-wraps/object', '{}');

        self::assertSame(500, $response->response->statusCode);
        self::assertStringNotContainsString('no encoder', $response->response->body);
    }

    #[Test]
    public function itRendersAFailureToResolveThePublicUriBeforeAnyStageRuns(): void
    {
        $this->uriFailure = new UcpProtocolException(ProtocolErrorCode::InvalidRequest, 'The Host header is missing.');

        $response = $this->handle('GET', '/ucp/v1/gift-wraps/1');
        $body = WireJson::object($response->response->body);

        self::assertSame(422, $response->response->statusCode);
        self::assertSame('The Host header is missing.', WireJson::at($body, 'content'));
    }

    #[Test]
    public function itAnswers404WhenNoStageHandlesTheRequest(): void
    {
        $this->withDefaultStages = false;

        $response = $this->handle('GET', '/ucp/v1/gift-wraps/1');

        self::assertSame(404, $response->response->statusCode);
        self::assertSame('endpoint_not_found', WireJson::at(WireJson::object($response->response->body), 'code'));
    }

    /**
     * @param array<string, string> $headers
     */
    private function handle(string $method, string $path, string $body = '', array $headers = [], Transport $transport = Transport::Rest, ?UcpProtocolVersion $routeVersion = null): TransportResponse
    {
        $http = new HttpRequest($method, self::BASE . $path, $headers, [], $body);

        return $this->kernel()->handle(new TransportRequest($transport, $http, $routeVersion));
    }

    private function kernel(): UcpKernel
    {
        $pack = $this->createMock(ProtocolPackInterface::class);
        $pack->method('version')->willReturn(UcpProtocolVersion::V20260825);
        $pack->method('mapCapabilityName')->willReturnCallback(static fn (UcpCapability $capability): string => $capability->value);
        $decoder = $this->createMock(WireDecoderInterface::class);
        $decoder->method('supports')->willReturn(false);
        $pack->method('wireDecoder')->willReturn($decoder);
        $encoder = $this->createMock(WireEncoderInterface::class);
        $encoder->method('supports')->willReturn($this->encoderSupportsObjects);
        $encoder->method('encode')->willReturn(['note' => 'encoded']);
        $pack->method('wireEncoder')->willReturn($encoder);
        $pack->method('spec')->willReturn(new ProtocolSpecMetadata(UcpProtocolVersion::V20260825, 'https://ucp.dev', 'keys', false, 'wba', [], 'dev.ucp.payment.'));
        $pack->method('profileCodec')->willReturn($this->createMock(ProfileWireCodecInterface::class));

        $events = $this->createMock(EventDispatcherInterface::class);
        $events->method('dispatch')->willReturnCallback(function (object $event): object {
            $this->events[] = $event;

            return $event;
        });

        $uris = $this->createMock(PublicRequestUriResolverInterface::class);
        $uris->method('resolve')->willReturnCallback(function (HttpRequest $request): string {
            if ($this->uriFailure !== null) {
                throw $this->uriFailure;
            }

            return $request->absoluteUri;
        });
        $configs = $this->createMock(RuntimeConfigResolverInterface::class);
        $configs->method('resolve')->willReturnCallback(fn (): RuntimeConfig => $this->config);
        $validator = $this->createMock(SchemaValidatorInterface::class);
        $validator->method('validate')->willReturn([]);

        $envelopes = new ResponseEnvelopeAssembler();
        $registry = new OperationRegistry([new GiftWrapModule()]);
        $stages = $this->withDefaultStages ? [
            new TransportAvailabilityStage(),
            new BodySizeLimitStage(),
            new ProtocolVersionStage(new ProtocolPackRegistry([$pack]), $events),
            new OperationDispatchStage(new UcpOperationBus($registry, $validator, $envelopes), [new RestTransportBinding($registry)]),
            ...$this->extraStages,
        ] : $this->extraStages;

        return new UcpKernel($stages, $uris, $configs, $envelopes, new RestErrorRenderer(), new JsonRpcErrorRenderer(), $this->logger);
    }

    /**
     * @param \Closure(RequestContext, \Closure(RequestContext): TransportResponse): TransportResponse $behaviour
     */
    private function stage(int $order, \Closure $behaviour): PipelineStageInterface
    {
        return new class ($order, $behaviour) implements PipelineStageInterface {
            /**
             * @param \Closure(RequestContext, \Closure(RequestContext): TransportResponse): TransportResponse $behaviour
             */
            public function __construct(private readonly int $order, private readonly \Closure $behaviour)
            {
            }

            public function order(): int
            {
                return $this->order;
            }

            public function process(RequestContext $context, $next): TransportResponse
            {
                return ($this->behaviour)($context, $next);
            }
        };
    }
}

/**
 * A module the kernel has never heard of: proof that a new capability needs no kernel change.
 */
final class GiftWrapModule implements CapabilityModuleInterface
{
    public function capabilities(): array
    {
        return ['com.example.gift_wrap'];
    }

    public function operations(): array
    {
        return [
            new OperationDefinition('create_gift_wrap', 'com.example.gift_wrap', 'POST', '/gift-wraps', successStatus: 201),
            new OperationDefinition('get_gift_wrap', 'com.example.gift_wrap', 'GET', '/gift-wraps/{id}', hasPayload: false),
            new OperationDefinition('create_gift_wrap_object', 'com.example.gift_wrap', 'POST', '/gift-wraps/object'),
        ];
    }

    public function execute(OperationCall $call, object|array $command, RequestContext $context): object|array
    {
        if ($call->operation === 'create_gift_wrap_object') {
            return new \stdClass();
        }

        if ($call->operation === 'get_gift_wrap') {
            if ($call->resourceId === 'missing') {
                throw ResourceNotFoundException::forResource('gift wrap', 'missing');
            }

            return ['id' => $call->resourceId];
        }

        $note = is_array($command) && is_string($command['note'] ?? null) ? $command['note'] : '';

        if ($note === 'refuse') {
            throw new BusinessOutcomeException('wrap_unavailable', 'No wrapping paper left.', \Ucp\Sdk\Error\MessageSeverity::Recoverable, '$.note');
        }

        return ['note' => $note];
    }
}
