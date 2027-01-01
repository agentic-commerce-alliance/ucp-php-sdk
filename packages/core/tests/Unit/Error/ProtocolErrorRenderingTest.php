<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Error;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Error\BearerChallengeException;
use Ucp\Sdk\Error\BusinessOutcomeException;
use Ucp\Sdk\Error\JsonRpcErrorRenderer;
use Ucp\Sdk\Error\ProtocolError;
use Ucp\Sdk\Error\ProtocolErrorCatalog;
use Ucp\Sdk\Error\ProtocolErrorDescriptor;
use Ucp\Sdk\Error\RestErrorRenderer;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Internal\ErrorMessages;
use Ucp\Sdk\Internal\Json;
use Ucp\Sdk\Tests\Support\WireJson;

/**
 * Expected statuses and JSON-RPC codes are copied from the UCP overview's "Error Codes" tables and
 * `signatures.md`, not computed from the catalog under test.
 */
#[CoversClass(ProtocolErrorCatalog::class)]
#[CoversClass(RestErrorRenderer::class)]
#[CoversClass(JsonRpcErrorRenderer::class)]
#[CoversClass(Json::class)]
#[CoversClass(ProtocolErrorDescriptor::class)]
#[CoversClass(ProtocolError::class)]
#[CoversClass(UcpProtocolException::class)]
#[CoversClass(BusinessOutcomeException::class)]
#[CoversClass(ErrorMessages::class)]
final class ProtocolErrorRenderingTest extends TestCase
{
    /**
     * @return \Generator<string, array{string, int, int}>
     */
    public static function transportErrors(): \Generator
    {
        yield 'signature_missing' => ['signature_missing', 401, -32000];
        yield 'signature_invalid' => ['signature_invalid', 401, -32000];
        yield 'key_not_found' => ['key_not_found', 401, -32000];
        yield 'digest_mismatch' => ['digest_mismatch', 400, -32600];
        yield 'algorithm_unsupported' => ['algorithm_unsupported', 400, -32600];
        yield 'invalid_profile_url' => ['invalid_profile_url', 400, -32001];
        yield 'identity_required' => ['identity_required', 401, -32000];
        yield 'insufficient_scope' => ['insufficient_scope', 403, -32000];
        yield 'profile_not_trusted' => ['profile_not_trusted', 403, -32000];
        yield 'profile_unreachable' => ['profile_unreachable', 424, -32001];
        yield 'profile_malformed' => ['profile_malformed', 422, -32001];
        yield 'version_unsupported' => ['version_unsupported', 422, -32001];
        yield 'idempotency_conflict' => ['idempotency_conflict', 409, -32000];
        yield 'rate_limited' => ['rate_limited', 429, -32000];
        yield 'internal_error' => ['internal_error', 500, -32603];
        yield 'service_unavailable' => ['service_unavailable', 503, -32000];
        yield 'payload_too_large' => ['payload_too_large', 413, -32600];
        yield 'invalid_request' => ['invalid_request', 422, -32602];
        yield 'endpoint_not_found' => ['endpoint_not_found', 404, -32601];
        yield 'parse_error' => ['parse_error', 400, -32700];
    }

    /**
     * @return \Generator<string, array{string}>
     */
    public static function businessOutcomes(): \Generator
    {
        yield 'not_found' => ['not_found'];
        yield 'capabilities_incompatible' => ['capabilities_incompatible'];
    }

    #[Test]
    #[DataProvider('transportErrors')]
    public function itRendersEveryTransportErrorOnRestWithTheSpecStatusAndBody(string $code, int $httpStatus, int $jsonRpcCode): void
    {
        $descriptor = ProtocolErrorCatalog::forCode($code);

        $response = (new RestErrorRenderer())->render(new ProtocolError($descriptor, 'Something specific.'));
        $body = WireJson::object($response->body);

        self::assertSame($httpStatus, $response->statusCode);
        self::assertSame('application/json', $response->headers['Content-Type']);
        self::assertSame(['code' => $code, 'content' => 'Something specific.'], $body);
    }

    #[Test]
    #[DataProvider('transportErrors')]
    public function itRendersEveryTransportErrorAsAJsonRpcErrorObject(string $code, int $httpStatus, int $jsonRpcCode): void
    {
        $descriptor = ProtocolErrorCatalog::forCode($code);

        $response = (new JsonRpcErrorRenderer())->render(new ProtocolError($descriptor, 'Something specific.'), 7);
        $body = WireJson::object($response->body);

        // JSON-RPC 2.0 section 5: "jsonrpc" is exactly "2.0", the response echoes the request id,
        // "error" is present and "result" is not.
        self::assertSame('2.0', WireJson::at($body, 'jsonrpc'));
        self::assertSame(7, WireJson::at($body, 'id'));
        self::assertArrayHasKey('error', $body);
        self::assertArrayNotHasKey('result', $body);
        // Section 5.1: "code" is an integer, "message" a string.
        self::assertSame($jsonRpcCode, WireJson::at($body, 'error', 'code'));
        self::assertIsString(WireJson::at($body, 'error', 'message'));
        // UCP's error table puts the UCP code and content under error.data.
        self::assertSame($code, WireJson::at($body, 'error', 'data', 'code'));
        self::assertSame('Something specific.', WireJson::at($body, 'error', 'data', 'content'));
        self::assertSame($httpStatus, $response->statusCode);
    }

    #[Test]
    #[DataProvider('businessOutcomes')]
    public function itKeepsBusinessOutcomesAtHttp200WithoutAJsonRpcErrorCode(string $code): void
    {
        $descriptor = ProtocolErrorCatalog::forCode($code);

        self::assertTrue($descriptor->isBusinessOutcome);
        self::assertSame(200, $descriptor->httpStatus);
        self::assertNull($descriptor->jsonRpcCode);
    }

    #[Test]
    #[DataProvider('businessOutcomes')]
    public function itRefusesToRenderABusinessOutcomeAsAJsonRpcError(string $code): void
    {
        $this->expectException(\LogicException::class);

        (new JsonRpcErrorRenderer())->render(new ProtocolError(ProtocolErrorCatalog::forCode($code), 'x'));
    }

    #[Test]
    public function itRendersAJsonRpcErrorWithANullIdWhenTheRequestIdIsUnknown(): void
    {
        $response = (new JsonRpcErrorRenderer())->render(ProtocolErrorCatalog::resolve(new \RuntimeException('boom')));
        $body = WireJson::object($response->body);

        self::assertArrayHasKey('id', $body);
        self::assertNull(WireJson::at($body, 'id'));
    }

    #[Test]
    public function itResolvesTheCatalogEntryByWireCode(): void
    {
        $descriptor = ProtocolErrorCatalog::forCode('digest_mismatch');

        self::assertSame('digest_mismatch', $descriptor->ucpCode);
        self::assertSame(400, $descriptor->httpStatus);
        self::assertSame(-32600, $descriptor->jsonRpcCode);
    }

    #[Test]
    public function itRejectsAnUnknownWireCode(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ProtocolErrorCatalog::forCode('no_such_code');
    }

    #[Test]
    public function itAddsRetryAfterToRestAndToJsonRpcForRateLimiting(): void
    {
        $error = new ProtocolError(ProtocolErrorCatalog::forCode('rate_limited')->withRetryAfter(30), 'Slow down.');

        $rest = (new RestErrorRenderer())->render($error);
        $rpc = (new JsonRpcErrorRenderer())->render($error, 1);
        $rpcBody = WireJson::object($rpc->body);

        self::assertSame(429, $rest->statusCode);
        self::assertSame('30', $rest->headers['Retry-After']);
        self::assertSame(30, WireJson::at($rpcBody, 'error', 'data', 'retry_after'));
    }

    #[Test]
    public function itSendsTheBearerChallengeOnRestAndOnJsonRpc(): void
    {
        $error = ProtocolErrorCatalog::resolve(BearerChallengeException::identityRequired('https://shop.example', 'https://shop.example/.well-known/oauth-protected-resource'));

        $rest = (new RestErrorRenderer())->render($error);
        $rpc = (new JsonRpcErrorRenderer())->render($error, 1);

        $challenge = 'Bearer realm="https://shop.example", resource_metadata="https://shop.example/.well-known/oauth-protected-resource"';
        self::assertSame(401, $rest->statusCode);
        self::assertSame($challenge, $rest->headers['WWW-Authenticate']);
        self::assertSame('application/json', $rest->headers['Content-Type']);
        self::assertSame($challenge, $rpc->headers['WWW-Authenticate']);
    }

    #[Test]
    public function itTurnsAnUnreachableProfileWithABackoffIntoA503WithRetryAfter(): void
    {
        $error = new ProtocolError(ProtocolErrorCatalog::forCode('profile_unreachable')->withRetryAfter(60), 'Try later.');

        $response = (new RestErrorRenderer())->render($error);

        self::assertSame(503, $response->statusCode);
        self::assertSame('60', $response->headers['Retry-After']);
    }

    #[Test]
    public function itAddsContinueUrlAndSchemaViolationMessagesWhenPresent(): void
    {
        $error = new ProtocolError(
            ProtocolErrorCatalog::forCode('invalid_request'),
            'Invalid.',
            'https://shop.example/continue',
            null,
            [['path' => '$.line_items', 'content' => 'is required']],
        );

        $body = WireJson::object((new RestErrorRenderer())->render($error)->body);

        self::assertSame('https://shop.example/continue', WireJson::at($body, 'continue_url'));
        self::assertSame('$.line_items', WireJson::at($body, 'messages', 0, 'path'));
        self::assertSame('invalid_request', WireJson::at($body, 'messages', 0, 'code'));
    }

    #[Test]
    public function itNeverLeaksAnUnexpectedExceptionMessage(): void
    {
        $error = ProtocolErrorCatalog::resolve(new \RuntimeException('SQLSTATE[42S02]: secret table'));

        self::assertSame('internal_error', $error->descriptor->ucpCode);
        self::assertStringNotContainsString('SQLSTATE', $error->content);
    }

    #[Test]
    public function itCarriesTheContinueUrlAndSchemaViolationsInTheJsonRpcErrorData(): void
    {
        $descriptor = ProtocolErrorCatalog::forCode('invalid_request');
        $error = new ProtocolError($descriptor, 'Invalid.', 'https://shop.example/help', null, [['path' => '$.note', 'content' => 'Too long.'], ['path' => null, 'content' => 'Unknown field.']]);

        $body = WireJson::object((new JsonRpcErrorRenderer())->render($error, 'req-1')->body);

        self::assertSame('req-1', WireJson::at($body, 'id'));
        self::assertSame(-32602, WireJson::at($body, 'error', 'code'));
        self::assertSame('Invalid.', WireJson::at($body, 'error', 'message'));
        self::assertSame('https://shop.example/help', WireJson::at($body, 'error', 'data', 'continue_url'));
        self::assertSame(
            [
                ['type' => 'error', 'code' => 'invalid_request', 'content' => 'Too long.', 'severity' => 'unrecoverable', 'path' => '$.note'],
                ['type' => 'error', 'code' => 'invalid_request', 'content' => 'Unknown field.', 'severity' => 'unrecoverable'],
            ],
            WireJson::at($body, 'error', 'data', 'messages'),
        );
    }

    #[Test]
    public function itRendersABusinessOutcomeAsAJsonRpcResultWithStructuredContentAndATextMirror(): void
    {
        $envelope = ['ucp' => ['version' => '2026-08-25', 'status' => 'error'], 'messages' => [['type' => 'error', 'code' => 'not_found']]];

        $response = (new JsonRpcErrorRenderer())->renderBusinessOutcome($envelope, 7);
        $body = WireJson::object($response->body);

        self::assertSame(200, $response->statusCode);
        self::assertSame('2.0', WireJson::at($body, 'jsonrpc'));
        self::assertSame(7, WireJson::at($body, 'id'));
        self::assertFalse(WireJson::has($body, 'error'));
        self::assertSame($envelope, WireJson::at($body, 'result', 'structuredContent'));
        self::assertSame('text', WireJson::at($body, 'result', 'content', 0, 'type'));
        self::assertSame(Json::encode($envelope), WireJson::at($body, 'result', 'content', 0, 'text'));
        self::assertTrue(WireJson::at($body, 'result', 'isError'));
    }
}
