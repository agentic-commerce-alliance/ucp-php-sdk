<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Kernel;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Kernel\Operation\A2aTransportBinding;
use Ucp\Sdk\Kernel\Operation\CapabilityModuleInterface;
use Ucp\Sdk\Kernel\Operation\OperationDefinition;
use Ucp\Sdk\Kernel\Operation\OperationRegistry;
use Ucp\Sdk\Kernel\Operation\UcpOperationBus;
use Ucp\Sdk\Kernel\Operation\VersionScopedModuleInterface;
use Ucp\Sdk\Kernel\Pipeline\OperationDispatchStage;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Kernel\ResponseEnvelopeAssembler;
use Ucp\Sdk\Service\SchemaValidatorInterface;
use Ucp\Sdk\Tests\Support\WireJson;

#[CoversClass(A2aTransportBinding::class)]
#[CoversClass(OperationDispatchStage::class)]
final class A2aTransportBindingTest extends TestCase
{
    /** @var CapabilityModuleInterface&MockObject */
    private CapabilityModuleInterface $module;

    private A2aTransportBinding $binding;

    /** @var array<string, string> */
    private array $headers = ['X-A2A-Extensions' => 'https://ucp.dev/2026-08-25/specification/reference'];

    protected function setUp(): void
    {
        $this->module = $this->createMock(CapabilityModuleInterface::class);
        $this->module->method('capabilities')->willReturn(['dev.ucp.shopping.checkout']);
        $this->module->method('operations')->willReturn([
            new OperationDefinition('create_checkout', 'dev.ucp.shopping.checkout', 'POST', '/checkout-sessions', a2aActions: ['create_checkout']),
            new OperationDefinition('get_checkout', 'dev.ucp.shopping.checkout', 'GET', '/checkout-sessions/{id}', hasPayload: false),
        ]);

        $this->binding = new A2aTransportBinding(new OperationRegistry([$this->module]));
    }

    #[Test]
    public function aTextOnlyMessageIsAnsweredWithAnAgentMessageNamingTheActions(): void
    {
        $this->module->expects(self::never())->method('execute');
        $stage = new OperationDispatchStage(new UcpOperationBus(new OperationRegistry([$this->module]), $this->createMock(SchemaValidatorInterface::class), new ResponseEnvelopeAssembler()), [$this->binding]);
        $context = $this->context([['kind' => 'text', 'text' => 'Do you sell shoes?']])->withAttribute(RequestContext::ATTR_JSON_RPC_ID, 1);

        $response = $stage->process($context, static fn () => self::fail('Dispatch is the last stage.'))->response;

        $rpc = WireJson::object($response->body);
        self::assertSame(200, $response->statusCode);
        self::assertSame(1, WireJson::at($rpc, 'id'));
        self::assertSame('agent', WireJson::at($rpc, 'result', 'role'));
        self::assertSame('message', WireJson::at($rpc, 'result', 'kind'));
        self::assertSame('ctx-7', WireJson::at($rpc, 'result', 'contextId'));
        self::assertSame('text', WireJson::at($rpc, 'result', 'parts', 0, 'kind'));
        self::assertSame(
            'This agent acts on structured UCP requests. Send a data part whose "a2a.ucp.action" is one of: create_checkout, get_checkout.',
            WireJson::at($rpc, 'result', 'parts', 0, 'text'),
        );
    }

    #[Test]
    public function theActionListLeavesOutOperationsTheRequestVersionDoesNotServe(): void
    {
        $location = $this->createMock(VersionScopedModuleInterface::class);
        $location->method('capabilities')->willReturn(['dev.ucp.common.location.search']);
        $location->method('operations')->willReturn([new OperationDefinition('search_locations', 'dev.ucp.common.location.search', 'POST', '/locations/search')]);
        $location->method('availableIn')->willReturn([UcpProtocolVersion::V20260825]);
        $binding = new A2aTransportBinding(new OperationRegistry([$this->module, $location]));
        $this->headers = [];
        $context = $this->context([['kind' => 'text', 'text' => 'Any stores nearby?']]);
        $context08 = new RequestContext($context->transport, $context->request, $context->config, $context->requestId, UcpProtocolVersion::V20260408);

        $text25 = WireJson::at(WireJson::object((string) $binding->directReply($context)?->body), 'result', 'parts', 0, 'text');
        $text08 = WireJson::at(WireJson::object((string) $binding->directReply($context08)?->body), 'result', 'parts', 0, 'text');

        self::assertIsString($text25);
        self::assertIsString($text08);
        self::assertStringEndsWith('one of: create_checkout, get_checkout, search_locations.', $text25);
        self::assertStringEndsWith('one of: create_checkout, get_checkout.', $text08);
    }

    #[Test]
    public function anExtensionListNamingTheReleaseUriAmongOthersActivatesUcp(): void
    {
        $this->headers = ['X-A2A-Extensions' => 'https://example.com/other-extension, https://ucp.dev/2026-08-25/specification/reference'];

        self::assertSame('create_checkout', $this->binding->resolve($this->context([['kind' => 'data', 'data' => ['a2a.ucp.action' => 'create_checkout']]]))->operation);
    }

    #[Test]
    public function anExtensionUriThatOnlyStartsLikeTheReleaseUriIsRefused(): void
    {
        $this->headers = ['X-A2A-Extensions' => 'https://ucp.dev/2026-08-25/specification/reference-evil'];

        $this->expectException(UcpProtocolException::class);
        $this->expectExceptionMessage('X-A2A-Extensions does not reference a supported UCP extension URI.');

        $this->binding->resolve($this->context([['kind' => 'data', 'data' => ['a2a.ucp.action' => 'create_checkout']]]));
    }

    #[Test]
    public function anotherReleasesExtensionUriIsRefused(): void
    {
        $this->headers = ['X-A2A-Extensions' => 'https://ucp.dev/2026-04-08/specification/reference'];

        $this->expectException(UcpProtocolException::class);
        $this->expectExceptionMessage('X-A2A-Extensions does not reference a supported UCP extension URI.');

        $this->binding->resolve($this->context([['kind' => 'data', 'data' => ['a2a.ucp.action' => 'create_checkout']]]));
    }

    #[Test]
    public function aTextOnlyMessageNamesNoOperationToTheStagesBeforeDispatch(): void
    {
        $stage = new OperationDispatchStage(new UcpOperationBus(new OperationRegistry([$this->module]), $this->createMock(SchemaValidatorInterface::class), new ResponseEnvelopeAssembler()), [$this->binding]);

        self::assertNull($stage->resolve($this->context([['kind' => 'text', 'text' => 'Do you sell shoes?']])));
    }

    #[Test]
    public function aMessageWithAnActionNamesItsOperationToTheStagesBeforeDispatch(): void
    {
        $stage = new OperationDispatchStage(new UcpOperationBus(new OperationRegistry([$this->module]), $this->createMock(SchemaValidatorInterface::class), new ResponseEnvelopeAssembler()), [$this->binding]);
        $context = $this->context([['kind' => 'data', 'data' => ['a2a.ucp.action' => 'create_checkout', 'a2a.ucp.payload' => ['currency' => 'EUR']]]]);

        self::assertSame('create_checkout', $stage->resolve($context)?->operation);
    }

    #[Test]
    public function aMessageWithAnActionIsLeftToResolve(): void
    {
        $context = $this->context([
            ['kind' => 'text', 'text' => 'Start a checkout.'],
            ['kind' => 'data', 'data' => ['a2a.ucp.action' => 'create_checkout', 'a2a.ucp.payload' => ['currency' => 'EUR']]],
        ]);

        self::assertNull($this->binding->directReply($context));
        self::assertSame('create_checkout', $this->binding->resolve($context)->operation);
    }

    #[Test]
    public function anEmptyObjectMemberStaysAnObjectInThePayloadSchemaValidationReads(): void
    {
        $call = $this->binding->resolve($this->context([['kind' => 'data', 'data' => ['a2a.ucp.action' => 'create_checkout', 'a2a.ucp.payload' => ['buyer' => new \stdClass()]]]]));

        self::assertSame(['buyer' => []], $call->payload);
        self::assertEquals((object) ['buyer' => new \stdClass()], $call->wirePayload);
    }

    #[Test]
    public function aListUnderAPayloadKeyIsNotTakenAsThePayload(): void
    {
        $call = $this->binding->resolve($this->context([['kind' => 'data', 'data' => ['a2a.ucp.action' => 'create_checkout', 'payload' => ['sku-1'], 'a2a.ucp.checkout' => ['currency' => 'EUR']]]]));

        self::assertSame(['currency' => 'EUR'], $call->payload);
    }

    #[Test]
    public function withoutAPayloadKeyTheDataPartLessItsActionKeysIsThePayload(): void
    {
        $call = $this->binding->resolve($this->context([['kind' => 'data', 'data' => ['a2a.ucp.action' => 'get_checkout', 'a2a.ucp.idempotency_key' => 'k-1', 'id' => 'chk_1']]]));

        self::assertSame(['id' => 'chk_1'], $call->payload);
        self::assertSame('chk_1', $call->resourceId);
    }

    #[Test]
    public function aMessageWithNeitherTextNorAnActionIsStillRefused(): void
    {
        $context = $this->context([['kind' => 'data', 'data' => ['note' => 'no action']]]);

        self::assertNull($this->binding->directReply($context));
        $this->expectExceptionObject(new UcpProtocolException(ProtocolErrorCode::InvalidRequest, 'A2A message contains no data part with an "action" or "a2a.ucp.action" key.'));
        $this->binding->resolve($context);
    }

    #[Test]
    public function aTextMessageUnderAForeignExtensionIsStillRefused(): void
    {
        $this->headers = ['X-A2A-Extensions' => 'https://other.example/extension'];
        $context = $this->context([['kind' => 'text', 'text' => 'hello']]);

        self::assertNull($this->binding->directReply($context));
        $this->expectException(UcpProtocolException::class);
        $this->binding->resolve($context);
    }

    /**
     * @param list<array<string, mixed>> $parts
     */
    private function context(array $parts): RequestContext
    {
        $body = json_encode([
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'message/send',
            'params' => ['message' => ['role' => 'user', 'kind' => 'message', 'messageId' => 'm-1', 'contextId' => 'ctx-7', 'parts' => $parts]],
        ], \JSON_THROW_ON_ERROR);

        return new RequestContext(
            Transport::A2a,
            new HttpRequest('POST', 'https://shop.example/ucp/a2a', $this->headers, [], $body),
            RuntimeConfig::builder('https://shop.example')->build(),
            'req-a2a',
        );
    }
}
