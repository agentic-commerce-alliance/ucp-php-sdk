<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Kernel;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Domain\Http\HttpResponse;
use Ucp\Sdk\Domain\Http\TransportResponse;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpResponseStatus;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Kernel\Operation\CapabilityModuleInterface;
use Ucp\Sdk\Kernel\Operation\McpTransportBinding;
use Ucp\Sdk\Kernel\Operation\OperationDefinition;
use Ucp\Sdk\Kernel\Operation\OperationRegistry;
use Ucp\Sdk\Kernel\Operation\OperationResult;
use Ucp\Sdk\Kernel\Pipeline\JsonRpcEnvelopeStage;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Tests\Support\WireJson;

#[CoversClass(McpTransportBinding::class)]
#[CoversClass(JsonRpcEnvelopeStage::class)]
final class McpTransportBindingTest extends TestCase
{
    private OperationDefinition $updateCheckout;

    private McpTransportBinding $binding;

    protected function setUp(): void
    {
        $this->updateCheckout = new OperationDefinition('update_checkout', 'dev.ucp.shopping.checkout', 'PUT', '/checkout-sessions/{id}', toolArgument: 'checkout');
        $module = $this->createMock(CapabilityModuleInterface::class);
        $module->method('capabilities')->willReturn(['dev.ucp.shopping.checkout', 'dev.ucp.shopping.order']);
        $module->method('operations')->willReturn([
            $this->updateCheckout,
            new OperationDefinition('get_order', 'dev.ucp.shopping.order', 'GET', '/orders/{id}', hasPayload: false),
        ]);

        $this->binding = new McpTransportBinding(new OperationRegistry([$module]));
    }

    #[Test]
    public function itResolvesAToolCallShapedLikeTheUcpBindingAndLiftsMetaIntoAttributes(): void
    {
        $context = $this->throughEnvelopeStage([
            'jsonrpc' => '2.0',
            'id' => 7,
            'method' => 'tools/call',
            'params' => [
                'name' => 'update_checkout',
                'arguments' => [
                    'meta' => [
                        'ucp-agent' => ['profile' => 'https://agent.example/profile.json'],
                        'idempotency-key' => '0b5c6f0e-8a8f-4f3e-9a35-1f6f3b1c2d4e',
                    ],
                    'id' => 'chk_1',
                    'checkout' => ['buyer' => ['email' => 'jane@example.com']],
                ],
            ],
        ]);

        $call = $this->binding->resolve($context);

        self::assertSame('update_checkout', $call->operation);
        self::assertSame('chk_1', $call->resourceId);
        self::assertSame(['id' => 'chk_1'], $call->pathParams);
        self::assertSame(['buyer' => ['email' => 'jane@example.com']], $call->payload);
        self::assertSame(7, $context->attribute(RequestContext::ATTR_JSON_RPC_ID));
        self::assertSame('0b5c6f0e-8a8f-4f3e-9a35-1f6f3b1c2d4e', $context->attribute(RequestContext::ATTR_IDEMPOTENCY_KEY));
        self::assertSame('https://agent.example/profile.json', $context->attribute(RequestContext::ATTR_AGENT_PROFILE_URI));
    }

    #[Test]
    public function aToolWithoutABodyNeedsOnlyItsId(): void
    {
        $call = $this->binding->resolve($this->context(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'get_order', 'arguments' => ['meta' => [], 'id' => 'ord_1']]]));

        self::assertSame('get_order', $call->operation);
        self::assertSame('ord_1', $call->resourceId);
        self::assertSame([], $call->payload);
        self::assertEquals(new \stdClass(), $call->wirePayload);
    }

    #[Test]
    public function itRendersTheUcpResponseAsStructuredContentWithASerializedMirror(): void
    {
        $context = $this->context(['jsonrpc' => '2.0', 'id' => 'rpc-1', 'method' => 'tools/call'])->withAttribute(RequestContext::ATTR_JSON_RPC_ID, 'rpc-1');
        $body = ['ucp' => ['version' => '2026-08-25', 'status' => 'success'], 'id' => 'chk_1', 'status' => 'incomplete'];

        $response = $this->binding->render($context, new OperationResult($this->updateCheckout, $body));

        $rpc = WireJson::object($response->body);
        $text = WireJson::at($rpc, 'result', 'content', 0, 'text');

        self::assertSame(200, $response->statusCode);
        self::assertSame('2.0', WireJson::at($rpc, 'jsonrpc'));
        self::assertSame('rpc-1', WireJson::at($rpc, 'id'));
        self::assertSame($body, WireJson::at($rpc, 'result', 'structuredContent'));
        self::assertSame('text', WireJson::at($rpc, 'result', 'content', 0, 'type'));
        self::assertIsString($text);
        self::assertSame($body, WireJson::object($text));
        self::assertFalse(WireJson::has($rpc, 'result', 'isError'));
    }

    #[Test]
    public function aBusinessOutcomeIsAFailedToolCall(): void
    {
        $context = $this->context(['jsonrpc' => '2.0', 'id' => 'rpc-1', 'method' => 'tools/call']);
        $body = ['ucp' => ['version' => '2026-08-25', 'status' => 'error'], 'messages' => [['type' => 'error', 'code' => 'not_found']]];

        $response = $this->binding->render($context, new OperationResult($this->updateCheckout, $body, 200, UcpResponseStatus::Error));

        $rpc = WireJson::object($response->body);
        self::assertSame(200, $response->statusCode);
        self::assertTrue(WireJson::at($rpc, 'result', 'isError'));
        self::assertSame($body, WireJson::at($rpc, 'result', 'structuredContent'));
    }

    #[Test]
    public function anEmptyObjectMemberStaysAnObjectInThePayloadSchemaValidationReads(): void
    {
        $call = $this->binding->resolve($this->context(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'update_checkout', 'arguments' => ['id' => 'chk_1', 'checkout' => ['buyer' => new \stdClass()]]]]));

        self::assertSame(['buyer' => []], $call->payload);
        self::assertEquals((object) ['buyer' => new \stdClass()], $call->wirePayload);
    }

    #[Test]
    public function argumentsThatAreAJsonListAreAnInvalidRequest(): void
    {
        $this->assertRefused(ProtocolErrorCode::InvalidRequest, ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'get_order', 'arguments' => ['ord_1']]]);
    }

    #[Test]
    public function aMethodOtherThanToolsCallIsNotFound(): void
    {
        $this->assertRefused(ProtocolErrorCode::EndpointNotFound, ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list']);
    }

    #[Test]
    public function anUnknownToolIsAnInvalidRequest(): void
    {
        $this->assertRefused(ProtocolErrorCode::InvalidRequest, ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'create_widget', 'arguments' => []]]);
    }

    #[Test]
    public function aToolAddressingAResourceNeedsAnId(): void
    {
        $this->assertRefused(ProtocolErrorCode::InvalidRequest, ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'update_checkout', 'arguments' => ['checkout' => ['buyer' => []]]]]);
    }

    #[Test]
    public function theBodyUnderTheLegacyPayloadNameIsNotAccepted(): void
    {
        $this->assertRefused(ProtocolErrorCode::InvalidRequest, ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'update_checkout', 'arguments' => ['id' => 'chk_1', 'payload' => ['buyer' => []]]]]);
    }

    #[Test]
    public function aJsonStringBodyIsNotAccepted(): void
    {
        $this->assertRefused(ProtocolErrorCode::InvalidRequest, ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'update_checkout', 'arguments' => ['id' => 'chk_1', 'checkout' => '{"buyer":{}}']]]);
    }

    /**
     * @param array<string, mixed> $request
     */
    private function assertRefused(ProtocolErrorCode $expected, array $request): void
    {
        try {
            $this->binding->resolve($this->context($request));
            self::fail('Expected a protocol exception.');
        } catch (UcpProtocolException $exception) {
            self::assertSame($expected, $exception->errorCode);
        }
    }

    /**
     * @param array<string, mixed> $request
     */
    private function throughEnvelopeStage(array $request): RequestContext
    {
        $seen = null;
        (new JsonRpcEnvelopeStage())->process($this->context($request), static function (RequestContext $context) use (&$seen): TransportResponse {
            $seen = $context;

            return new TransportResponse(Transport::Mcp, new HttpResponse(200));
        });
        self::assertInstanceOf(RequestContext::class, $seen);

        return $seen;
    }

    /**
     * @param array<string, mixed> $request
     */
    private function context(array $request): RequestContext
    {
        return new RequestContext(
            Transport::Mcp,
            new HttpRequest('POST', 'https://shop.example/ucp/mcp', [], [], json_encode($request, \JSON_THROW_ON_ERROR)),
            RuntimeConfig::builder('https://shop.example')->build(),
            'req-mcp',
        );
    }
}
