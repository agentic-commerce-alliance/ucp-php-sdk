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
use Ucp\Sdk\Kernel\Pipeline\JsonRpcEnvelopeStage;
use Ucp\Sdk\Kernel\RequestContext;

#[CoversClass(JsonRpcEnvelopeStage::class)]
final class JsonRpcEnvelopeStageTest extends TestCase
{
    #[Test]
    public function anA2aMessageIdIsTheIdempotencyKey(): void
    {
        $context = $this->through(Transport::A2a, ['jsonrpc' => '2.0', 'id' => 3, 'method' => 'message/send', 'params' => ['message' => ['messageId' => 'm-42', 'parts' => []]]]);

        self::assertSame('m-42', $context->attribute(RequestContext::ATTR_IDEMPOTENCY_KEY));
        self::assertSame(3, $context->attribute(RequestContext::ATTR_JSON_RPC_ID));
    }

    #[Test]
    public function theMethodIsKeptForLaterStages(): void
    {
        $context = $this->through(Transport::Mcp, ['jsonrpc' => '2.0', 'method' => 'notifications/initialized']);

        self::assertSame('notifications/initialized', $context->attribute(RequestContext::ATTR_JSON_RPC_METHOD));
        self::assertNull($context->attribute(RequestContext::ATTR_JSON_RPC_ID));
    }

    #[Test]
    public function aBlankA2aMessageIdIsNoKey(): void
    {
        $context = $this->through(Transport::A2a, ['jsonrpc' => '2.0', 'id' => 3, 'method' => 'message/send', 'params' => ['message' => ['messageId' => ' ', 'parts' => []]]]);

        self::assertNull($context->attribute(RequestContext::ATTR_IDEMPOTENCY_KEY));
    }

    #[Test]
    public function anotherA2aMethodCarriesNoKey(): void
    {
        $context = $this->through(Transport::A2a, ['jsonrpc' => '2.0', 'id' => 3, 'method' => 'tasks/get', 'params' => ['message' => ['messageId' => 'm-42']]]);

        self::assertNull($context->attribute(RequestContext::ATTR_IDEMPOTENCY_KEY));
    }

    #[Test]
    public function aMessageIdOnMcpIsNotAKey(): void
    {
        $context = $this->through(Transport::Mcp, ['jsonrpc' => '2.0', 'id' => 3, 'method' => 'message/send', 'params' => ['message' => ['messageId' => 'm-42']]]);

        self::assertNull($context->attribute(RequestContext::ATTR_IDEMPOTENCY_KEY));
    }

    /**
     * @param array<string, mixed> $request
     */
    private function through(Transport $transport, array $request): RequestContext
    {
        $seen = null;
        $context = new RequestContext($transport, new HttpRequest('POST', 'https://shop.example/ucp/rpc', [], [], json_encode($request, \JSON_THROW_ON_ERROR)), RuntimeConfig::builder('https://shop.example')->build(), 'req-1');
        (new JsonRpcEnvelopeStage())->process($context, static function (RequestContext $context) use (&$seen, $transport): TransportResponse {
            $seen = $context;

            return new TransportResponse($transport, new HttpResponse(200));
        });
        self::assertInstanceOf(RequestContext::class, $seen);

        return $seen;
    }
}
