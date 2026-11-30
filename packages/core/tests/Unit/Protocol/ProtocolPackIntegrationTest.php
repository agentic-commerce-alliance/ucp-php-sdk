<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Protocol;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Config\SecurityConfig;
use Ucp\Sdk\Config\TransportConfig;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Domain\Http\HttpResponse;
use Ucp\Sdk\Domain\Http\TransportResponse;
use Ucp\Sdk\Domain\Profile\PlatformProfile;
use Ucp\Sdk\Domain\Security\AgentKeyDirectory;
use Ucp\Sdk\Enum\SignatureAlgorithm;
use Ucp\Sdk\Enum\SignaturePolicy;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpCapability;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Error\ProtocolErrorCatalog;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Kernel\Operation\A2aTransportBinding;
use Ucp\Sdk\Kernel\Operation\CapabilityModuleInterface;
use Ucp\Sdk\Kernel\Operation\OperationCall;
use Ucp\Sdk\Kernel\Operation\OperationDefinition;
use Ucp\Sdk\Kernel\Operation\OperationRegistry;
use Ucp\Sdk\Kernel\Operation\OperationResult;
use Ucp\Sdk\Kernel\Pipeline\JsonRpcEnvelopeStage;
use Ucp\Sdk\Kernel\Pipeline\ResponseSigningStage;
use Ucp\Sdk\Kernel\Pipeline\SignatureVerificationStage;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Protocol\CompositeWireDecoder;
use Ucp\Sdk\Protocol\CompositeWireEncoder;
use Ucp\Sdk\Protocol\SchemaDirection;
use Ucp\Sdk\Protocol\Version\V20260408\ProtocolPack as Pack20260408;
use Ucp\Sdk\Protocol\Version\V20260825\ProtocolPack as Pack20260825;
use Ucp\Sdk\Repository\ManagedSigningKeyRepositoryInterface;
use Ucp\Sdk\Repository\Record\SigningKeyRecord;
use Ucp\Sdk\Repository\Record\SigningKeyStatus;
use Ucp\Sdk\Security\DefaultSigningKeyManager;
use Ucp\Sdk\Security\Exception\MissingSignatureException;
use Ucp\Sdk\Security\Rfc9421RequestSigner;
use Ucp\Sdk\Service\ClockInterface;

#[CoversClass(Pack20260825::class)]
#[CoversClass(Pack20260408::class)]
#[CoversClass(CompositeWireDecoder::class)]
#[CoversClass(CompositeWireEncoder::class)]
#[CoversClass(SignatureVerificationStage::class)]
#[CoversClass(ResponseSigningStage::class)]
#[CoversClass(JsonRpcEnvelopeStage::class)]
#[CoversClass(A2aTransportBinding::class)]
final class ProtocolPackIntegrationTest extends TestCase
{
    #[Test]
    public function bothProtocolPacksResolveSchemasCapabilitiesAndCodecs(): void
    {
        $packNew = new Pack20260825();
        $packOld = new Pack20260408();

        self::assertSame(UcpProtocolVersion::V20260825, $packNew->version());
        self::assertSame(UcpProtocolVersion::V20260408, $packOld->version());
        self::assertDirectoryExists($packNew->schemaRootDirectory());
        self::assertDirectoryExists($packOld->schemaRootDirectory());

        self::assertSame('dev.ucp.common.payment.ap2_mandate', $packNew->mapCapabilityName(UcpCapability::PaymentAp2Mandate));
        self::assertSame('dev.ucp.shopping.ap2_mandate', $packOld->mapCapabilityName(UcpCapability::PaymentAp2Mandate));

        $searchReq = $packNew->resolveOperationSchema('search_catalog', SchemaDirection::Request);
        self::assertSame('shopping/catalog_search.json#/$defs/search_request', $searchReq->path);

        $locationReq = $packNew->resolveOperationSchema('search_locations', SchemaDirection::Request);
        self::assertSame('common/location_search.json#/$defs/search_request', $locationReq->path);

        $this->expectException(\InvalidArgumentException::class);
        $packOld->resolveOperationSchema('search_locations', SchemaDirection::Request);
    }

    #[Test]
    public function securityExceptionsMapThroughProtocolErrorCatalog(): void
    {
        $error = ProtocolErrorCatalog::resolve(new MissingSignatureException('Missing signature header.'));

        self::assertSame(ProtocolErrorCode::SignatureMissing->value, $error->descriptor->ucpCode);
        self::assertSame(401, $error->descriptor->httpStatus);
        self::assertSame(-32000, $error->descriptor->jsonRpcCode);
    }

    #[Test]
    public function signatureVerificationAndResponseSigningStagesVerifyAndSignHttpMessages(): void
    {
        $now = new \DateTimeImmutable('2026-11-30T12:00:00Z');
        $clock = $this->createMock(ClockInterface::class);
        $clock->method('now')->willReturn($now);

        $manager = new DefaultSigningKeyManager(clock: $clock);
        $agentKey = $manager->generate('agent-1', SignatureAlgorithm::Es256);
        $agentPublic = $manager->toPublicKey($agentKey);
        $merchantKey = $manager->generate('default', SignatureAlgorithm::Ed25519);

        $rawRequest = new HttpRequest(
            'POST',
            'https://shop.example/ucp/v1/carts',
            [
                'content-type' => 'application/json',
                'ucp-agent' => 'profile="https://agent.example/.well-known/ucp"',
            ],
            [],
            '{"line_items":[]}',
        );
        $signedHeaders = (new Rfc9421RequestSigner($clock))->sign($rawRequest, $agentKey);
        $signedRequest = new HttpRequest($rawRequest->method, $rawRequest->absoluteUri, array_merge($rawRequest->headers, $signedHeaders), $rawRequest->query, $rawRequest->body);

        $config = RuntimeConfig::builder('https://shop.example')
            ->withSecurity(new SecurityConfig(SignaturePolicy::Strict, true))
            ->build();

        $profile = new PlatformProfile(
            'https://agent.example/.well-known/ucp',
            '2026-08-25',
            keys: new AgentKeyDirectory('https://agent.example/.well-known/ucp', [$agentPublic]),
        );

        $context = (new RequestContext(Transport::Rest, $signedRequest, $config, 'req-1'))
            ->withAttribute(RequestContext::ATTR_PLATFORM_PROFILE, $profile);

        $verifyStage = new SignatureVerificationStage($clock);
        $capturedContext = null;
        $verifyStage->process($context, static function (RequestContext $next) use (&$capturedContext): TransportResponse {
            $capturedContext = $next;

            return new TransportResponse(Transport::Rest, new HttpResponse(200, ['content-type' => 'application/json'], '{"ok":true}'));
        });

        self::assertInstanceOf(RequestContext::class, $capturedContext);
        $result = $capturedContext->attribute(RequestContext::ATTR_SIGNATURE_RESULT);
        self::assertInstanceOf(\Ucp\Sdk\Domain\Security\SignatureVerificationResult::class, $result);
        self::assertTrue($result->verified);

        $repo = $this->createMock(ManagedSigningKeyRepositoryInterface::class);
        $repo->method('active')->willReturn([
            new SigningKeyRecord('default', $merchantKey->publicKeyPem, $merchantKey->privateKeyPem, $merchantKey->algorithm->value, 'OKP', 'sig', SigningKeyStatus::Active, 'Ed25519'),
        ]);

        $signStage = new ResponseSigningStage($repo, $clock);
        $signedResponse = $signStage->process($capturedContext, static fn (RequestContext $next): TransportResponse => new TransportResponse(
            Transport::Rest,
            new HttpResponse(200, ['content-type' => 'application/json'], '{"ok":true}'),
        ));

        self::assertArrayHasKey('signature', $signedResponse->response->headers);
        self::assertArrayHasKey('signature-input', $signedResponse->response->headers);
        self::assertArrayHasKey('content-digest', $signedResponse->response->headers);
    }

    #[Test]
    public function jsonRpcEnvelopeStageAndA2aBindingRoundTripMessageSend(): void
    {
        $def = new OperationDefinition('create_checkout', 'dev.ucp.shopping.checkout', 'POST', '/checkout-sessions', a2aActions: ['create_checkout']);
        $module = $this->createMock(CapabilityModuleInterface::class);
        $module->method('capabilities')->willReturn(['dev.ucp.shopping.checkout']);
        $module->method('operations')->willReturn([$def]);

        $registry = new OperationRegistry([$module]);
        $binding = new A2aTransportBinding($registry);

        $body = json_encode([
            'jsonrpc' => '2.0',
            'id' => 'rpc-42',
            'method' => 'message/send',
            'params' => [
                'message' => [
                    'role' => 'user',
                    'kind' => 'message',
                    'messageId' => 'm-1',
                    'contextId' => 'ctx-7',
                    'parts' => [
                        [
                            'kind' => 'data',
                            'data' => [
                                'a2a.ucp.action' => 'create_checkout',
                                'a2a.ucp.payload' => ['currency' => 'USD'],
                            ],
                        ],
                    ],
                ],
            ],
        ], \JSON_THROW_ON_ERROR);

        $config = RuntimeConfig::builder('https://shop.example')
            ->withTransport(new TransportConfig([Transport::Rest, Transport::A2a]))
            ->build();
        $request = new HttpRequest('POST', 'https://shop.example/ucp/a2a', ['X-A2A-Extensions' => 'https://ucp.dev/specification/reference?v=2026-08-25'], [], $body);
        $context = new RequestContext(Transport::A2a, $request, $config, 'req-a2a');

        $stage = new JsonRpcEnvelopeStage();
        $captured = null;
        $stage->process($context, static function (RequestContext $next) use (&$captured): TransportResponse {
            $captured = $next;

            return new TransportResponse(Transport::A2a, new HttpResponse(200, [], '{}'));
        });

        self::assertInstanceOf(RequestContext::class, $captured);
        self::assertSame('rpc-42', $captured->attribute(RequestContext::ATTR_JSON_RPC_ID));

        $call = $binding->resolve($captured);
        self::assertInstanceOf(OperationCall::class, $call);
        self::assertSame('create_checkout', $call->operation);
        self::assertSame(['currency' => 'USD'], $call->payload);

        $http = $binding->render($captured, new OperationResult($def, ['ucp' => ['version' => '2026-08-25'], 'id' => 'chk_1']));
        $decoded = json_decode($http->body, true, 512, \JSON_THROW_ON_ERROR);

        self::assertIsArray($decoded);
        self::assertSame('2.0', $decoded['jsonrpc']);
        self::assertSame('rpc-42', $decoded['id']);
        $result = $decoded['result'];
        self::assertIsArray($result);
        self::assertSame('agent', $result['role']);
        self::assertSame('ctx-7', $result['contextId']);
        $parts = $result['parts'];
        self::assertIsArray($parts);
        self::assertIsArray($parts[0]);
        $data = $parts[0]['data'];
        self::assertIsArray($data);
        $ucpResponse = $data['a2a.ucp.response'];
        self::assertIsArray($ucpResponse);
        self::assertSame('chk_1', $ucpResponse['id']);
    }
}
