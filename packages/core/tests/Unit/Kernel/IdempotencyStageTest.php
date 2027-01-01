<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Kernel;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Config\IdempotencyConfig;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Domain\Http\HttpResponse;
use Ucp\Sdk\Domain\Http\TransportResponse;
use Ucp\Sdk\Domain\Profile\PlatformProfile;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Kernel\Operation\CapabilityModuleInterface;
use Ucp\Sdk\Kernel\Operation\OperationCall;
use Ucp\Sdk\Kernel\Operation\OperationDefinition;
use Ucp\Sdk\Kernel\Operation\OperationRegistry;
use Ucp\Sdk\Kernel\Operation\TransportBindingInterface;
use Ucp\Sdk\Kernel\Operation\UcpOperationBus;
use Ucp\Sdk\Kernel\Pipeline\IdempotencyStage;
use Ucp\Sdk\Kernel\Pipeline\OperationDispatchStage;
use Ucp\Sdk\Kernel\Pipeline\StageOrder;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Kernel\ResponseEnvelopeAssembler;
use Ucp\Sdk\Repository\IdempotencyRepositoryInterface;
use Ucp\Sdk\Repository\Record\IdempotencyKey;
use Ucp\Sdk\Repository\Record\IdempotencyRecord;
use Ucp\Sdk\Service\SchemaValidatorInterface;

#[CoversClass(IdempotencyStage::class)]
#[CoversClass(StageOrder::class)]
final class IdempotencyStageTest extends TestCase
{
    private InMemoryIdempotencyRepository $repository;

    private IdempotencyStage $stage;

    private string $operation = 'create_checkout';

    private ?string $resourceId = null;

    private int $executions = 0;

    protected function setUp(): void
    {
        $this->repository = new InMemoryIdempotencyRepository();
        $this->operation = 'create_checkout';
        $this->resourceId = null;
        $this->executions = 0;

        $module = $this->createMock(CapabilityModuleInterface::class);
        $module->method('capabilities')->willReturn([]);
        $module->method('operations')->willReturn([
            new OperationDefinition('create_checkout', 'dev.ucp.shopping.checkout', 'POST', '/checkout-sessions', idempotent: true),
            new OperationDefinition('complete_checkout', 'dev.ucp.shopping.checkout', 'POST', '/checkout-sessions/{id}/complete', idempotent: true, mcpRequiresIdempotencyKey: true),
            new OperationDefinition('ask_business', 'dev.ucp.common.ask', 'POST', '/ask', idempotent: true, idempotencyKeyOptional: true),
            new OperationDefinition('get_checkout', 'dev.ucp.shopping.checkout', 'GET', '/checkout-sessions/{id}'),
        ]);
        $registry = new OperationRegistry([$module]);

        $bindings = [];
        foreach ([Transport::Rest, Transport::Mcp, Transport::A2a] as $transport) {
            $binding = $this->createMock(TransportBindingInterface::class);
            $binding->method('transport')->willReturn($transport);
            $binding->method('resolve')->willReturnCallback(fn (): OperationCall => new OperationCall($this->operation, [], $this->resourceId));
            $bindings[] = $binding;
        }

        $dispatch = new OperationDispatchStage(new UcpOperationBus($registry, $this->createMock(SchemaValidatorInterface::class), new ResponseEnvelopeAssembler()), $bindings);
        $this->stage = new IdempotencyStage($this->repository, $dispatch, $registry);
    }

    #[Test]
    public function itRunsBeforeNegotiationAndDispatch(): void
    {
        self::assertSame(StageOrder::IDEMPOTENCY, $this->stage->order());
        self::assertLessThan(StageOrder::NEGOTIATION, $this->stage->order());
    }

    #[Test]
    public function aRetryOfTheSameRequestReplaysTheExactBytesOfTheFirstResponse(): void
    {
        $first = $this->process($this->context('key-1', '{"a":1}', 'https://agent-a.example/profile'), 201, '{"ucp":{"payment_handlers":{}},"items":[]}');
        $second = $this->process($this->context('key-1', '{"a":1}', 'https://agent-a.example/profile'), 200, 'would be a different response');

        self::assertSame('{"ucp":{"payment_handlers":{}},"items":[]}', $second->response->body);
        self::assertSame($first->response->body, $second->response->body);
        self::assertSame(201, $second->response->statusCode);
        self::assertSame(1, $this->executions);
    }

    #[Test]
    public function aReplayKeepsAnEmptyObjectAndAnEmptyListApart(): void
    {
        $this->process($this->context('key-2', '{}', 'https://agent-a.example/profile'), 200, '{"empty_object":{},"empty_list":[]}');
        $replay = $this->process($this->context('key-2', '{}', 'https://agent-a.example/profile'), 200, 'unused');

        self::assertStringContainsString('"empty_object":{}', $replay->response->body);
        self::assertStringContainsString('"empty_list":[]', $replay->response->body);
    }

    #[Test]
    public function anotherAgentUsingTheSameKeyNeverSeesTheFirstAgentsResponse(): void
    {
        $this->process($this->context('shared-key', '{"a":1}', 'https://agent-a.example/profile'), 200, '{"secret":"for agent a"}');
        $b = $this->process($this->context('shared-key', '{"a":1}', 'https://agent-b.example/profile'), 200, '{"own":"for agent b"}');

        self::assertSame('{"own":"for agent b"}', $b->response->body);
        self::assertSame(2, $this->executions);
    }

    #[Test]
    public function theSameAgentMayReuseAKeyOnADifferentOperation(): void
    {
        $this->process($this->context('key-3', '{"a":1}', 'https://agent-a.example/profile'), 200, '{"op":"create"}');

        $this->operation = 'complete_checkout';
        $this->resourceId = 'chk_1';
        $other = $this->process($this->context('key-3', '{"a":1}', 'https://agent-a.example/profile'), 200, '{"op":"complete"}');

        self::assertSame('{"op":"complete"}', $other->response->body);
        self::assertSame(2, $this->executions);
    }

    #[Test]
    public function theSameKeyOnTheSameOperationForAnotherResourceIsAFreshRequest(): void
    {
        $this->operation = 'complete_checkout';
        $this->resourceId = 'chk_1';
        $this->process($this->context('key-4', '{}', 'https://agent-a.example/profile'), 200, '{"id":"chk_1"}');

        $this->resourceId = 'chk_2';
        $other = $this->process($this->context('key-4', '{}', 'https://agent-a.example/profile'), 200, '{"id":"chk_2"}');

        self::assertSame('{"id":"chk_2"}', $other->response->body);
    }

    #[Test]
    public function aDifferentBodyUnderTheSameKeyIsAConflict(): void
    {
        $this->process($this->context('key-5', '{"a":1}', 'https://agent-a.example/profile'), 200, '{}');

        $this->expectConflict();
        $this->process($this->context('key-5', '{"a":2}', 'https://agent-a.example/profile'), 200, '{}');
    }

    #[Test]
    public function aServerErrorIsNeverStoredSoTheRetryRunsAgain(): void
    {
        $this->process($this->context('key-6', '{}', 'https://agent-a.example/profile'), 503, '{"error":"down"}');
        $retry = $this->process($this->context('key-6', '{}', 'https://agent-a.example/profile'), 200, '{"ok":true}');

        self::assertSame('{"ok":true}', $retry->response->body);
        self::assertSame(2, $this->executions);
    }

    #[Test]
    public function aClientErrorResponseIsStoredAndReplayed(): void
    {
        $this->process($this->context('key-7', '{}', 'https://agent-a.example/profile'), 422, '{"error":"bad"}');
        $replay = $this->process($this->context('key-7', '{}', 'https://agent-a.example/profile'), 200, '{"ok":true}');

        self::assertSame(422, $replay->response->statusCode);
        self::assertSame('{"error":"bad"}', $replay->response->body);
    }

    #[Test]
    public function aThrownExceptionReleasesTheClaimAndIsNotReplayed(): void
    {
        $context = $this->context('key-8', '{}', 'https://agent-a.example/profile');

        try {
            $this->stage->process($context, static function (): never {
                throw new UcpProtocolException(ProtocolErrorCode::NotFound);
            });
            self::fail('Expected the exception to propagate.');
        } catch (UcpProtocolException $exception) {
            self::assertSame(ProtocolErrorCode::NotFound, $exception->errorCode);
        }

        self::assertSame([], $this->repository->records);
        self::assertSame('{"ok":true}', $this->process($context, 200, '{"ok":true}')->response->body);
    }

    #[Test]
    public function aRetryWhileTheFirstRequestIsStillRunningIsAConflict(): void
    {
        $context = $this->context('key-9', '{}', 'https://agent-a.example/profile');
        $nested = null;

        $this->stage->process($context, function () use ($context, &$nested): TransportResponse {
            try {
                $this->stage->process($context, fn (): TransportResponse => $this->respond(200, '{}'));
            } catch (UcpProtocolException $exception) {
                $nested = $exception;
            }

            return $this->respond(200, '{}');
        });

        self::assertInstanceOf(UcpProtocolException::class, $nested);
        self::assertSame(ProtocolErrorCode::IdempotencyConflict, $nested->errorCode);
        self::assertStringContainsString('still being processed', $nested->getMessage());
    }

    #[Test]
    public function aResponseTooLargeToKeepCannotBeReplayedAndSaysSo(): void
    {
        $config = RuntimeConfig::builder('https://shop.example')->withIdempotency(new IdempotencyConfig(maxStoredResponseBytes: 8))->build();
        $this->process($this->context('key-10', '{}', 'https://agent-a.example/profile', $config), 200, '{"too":"large to keep"}');

        try {
            $this->process($this->context('key-10', '{}', 'https://agent-a.example/profile', $config), 200, '{}');
            self::fail('Expected a conflict.');
        } catch (UcpProtocolException $exception) {
            self::assertSame(ProtocolErrorCode::IdempotencyConflict, $exception->errorCode);
            self::assertStringContainsString('too large', $exception->getMessage());
        }

        self::assertSame(1, $this->executions);
    }

    #[Test]
    public function aMissingKeyIsRefusedWhenTheConfigurationRequiresOne(): void
    {
        $config = RuntimeConfig::builder('https://shop.example')->withIdempotency(new IdempotencyConfig(required: true))->build();

        try {
            $this->process($this->context(null, '{}', 'https://agent-a.example/profile', $config), 200, '{}');
            self::fail('Expected a refusal.');
        } catch (UcpProtocolException $exception) {
            self::assertSame(ProtocolErrorCode::InvalidRequest, $exception->errorCode);
        }
    }

    #[Test]
    public function anOperationWhoseKeyIsOnlyRecommendedRunsWithoutOneWhenKeysAreRequired(): void
    {
        // services/common/rest.openapi.json: Idempotency-Key has "required": false on /ask.
        $this->operation = 'ask_business';
        $config = RuntimeConfig::builder('https://shop.example')->withIdempotency(new IdempotencyConfig(required: true))->build();

        $this->process($this->context(null, '{}', 'https://agent-a.example/profile', $config), 200, '{}');

        self::assertSame(1, $this->executions);
    }

    #[Test]
    public function anOperationWhoseKeyIsOnlyRecommendedStillReplaysARepeatedKey(): void
    {
        $this->operation = 'ask_business';

        $this->process($this->context('key-1', '{}', 'https://agent-a.example/profile'), 200, '{"answer":{"plain":"first"}}');
        $replay = $this->process($this->context('key-1', '{}', 'https://agent-a.example/profile'), 200, '{"answer":{"plain":"second"}}');

        self::assertSame('{"answer":{"plain":"first"}}', $replay->response->body);
        self::assertSame(1, $this->executions);
    }

    #[Test]
    public function anMcpToolWhoseBindingDoesNotRequireAKeyRunsWithoutOneWhenKeysAreRequired(): void
    {
        // shopping/checkout/mcp.md: only complete_checkout and cancel_checkout also require meta["idempotency-key"].
        $config = RuntimeConfig::builder('https://shop.example')->withIdempotency(new IdempotencyConfig(required: true))->build();
        $context = new RequestContext(Transport::Mcp, new HttpRequest('POST', 'https://shop.example/ucp/mcp', [], [], '{}'), $config, 'req-1');

        $this->process($context, 200, '{}');

        self::assertSame(1, $this->executions);
    }

    #[Test]
    public function anMcpToolWhoseBindingRequiresAKeyIsRefusedWithoutOneWhenKeysAreRequired(): void
    {
        $this->operation = 'complete_checkout';
        $this->resourceId = 'chk-1';
        $config = RuntimeConfig::builder('https://shop.example')->withIdempotency(new IdempotencyConfig(required: true))->build();
        $context = new RequestContext(Transport::Mcp, new HttpRequest('POST', 'https://shop.example/ucp/mcp', [], [], '{}'), $config, 'req-1');

        try {
            $this->process($context, 200, '{}');
            self::fail('Expected a refusal.');
        } catch (UcpProtocolException $exception) {
            self::assertSame(ProtocolErrorCode::InvalidRequest, $exception->errorCode);
        }

        self::assertSame(0, $this->executions);
    }

    #[Test]
    public function aMissingKeyJustRunsTheOperationWhenNoneIsRequired(): void
    {
        $this->process($this->context(null, '{}', 'https://agent-a.example/profile'), 200, '{}');
        $this->process($this->context(null, '{}', 'https://agent-a.example/profile'), 200, '{}');

        self::assertSame(2, $this->executions);
        self::assertSame([], $this->repository->records);
    }

    #[Test]
    public function aKeyOver255CharactersIsRefused(): void
    {
        $this->expectException(UcpProtocolException::class);
        $this->process($this->context(str_repeat('k', 256), '{}', 'https://agent-a.example/profile'), 200, '{}');
    }

    #[Test]
    public function anOperationThatIsNotIdempotentIsNotTracked(): void
    {
        $this->operation = 'get_checkout';
        $this->resourceId = 'chk_1';

        $this->process($this->context('key-11', '', 'https://agent-a.example/profile'), 200, '{}');
        $this->process($this->context('key-11', '', 'https://agent-a.example/profile'), 200, '{}');

        self::assertSame(2, $this->executions);
        self::assertSame([], $this->repository->records);
    }

    #[Test]
    public function aKeyCarriedAsAnAttributeCountsLikeTheHeader(): void
    {
        $context = $this->context(null, '{}', 'https://agent-a.example/profile')->withAttribute(RequestContext::ATTR_IDEMPOTENCY_KEY, 'from-meta');
        $this->process($context, 200, '{"n":1}');

        self::assertSame('{"n":1}', $this->process($context, 200, '{"n":2}')->response->body);
    }

    #[Test]
    public function aRequestWithoutAPlatformProfileIsScopedToAnAnonymousCaller(): void
    {
        $this->process($this->context('key-12', '{}', null), 200, '{"anon":true}');

        self::assertSame(hash('sha256', 'anonymous'), array_values($this->repository->records)[0]->key->agentProfileHash);
    }

    #[Test]
    public function theStoredScopeIsAHashOfTheProfileUriNeverTheUriItself(): void
    {
        $this->process($this->context('key-13', '{}', 'https://agent-a.example/profile'), 200, '{}');

        self::assertSame(hash('sha256', 'https://agent-a.example/profile'), array_values($this->repository->records)[0]->key->agentProfileHash);
    }

    #[Test]
    public function aStorageFailureFailsClosedWith503(): void
    {
        $this->repository->failing = true;

        try {
            $this->process($this->context('key-14', '{}', 'https://agent-a.example/profile'), 200, '{}');
            self::fail('Expected a 503.');
        } catch (UcpProtocolException $exception) {
            self::assertSame(ProtocolErrorCode::ServiceUnavailable, $exception->errorCode);
        }

        self::assertSame(0, $this->executions);
    }

    #[Test]
    public function aFailureToSaveTheResponseDoesNotFailTheRequest(): void
    {
        $this->repository->failOnSave = true;

        $response = $this->process($this->context('key-15', '{}', 'https://agent-a.example/profile'), 200, '{"done":true}');

        self::assertSame('{"done":true}', $response->response->body);
        self::assertSame([], $this->repository->records);
    }

    #[Test]
    public function aReplayIsMarkedAsOne(): void
    {
        $first = $this->process($this->context('key-16', '{"a":1}', 'https://agent-a.example/profile'), 201, '{"id":"chk_1"}');
        $replay = $this->process($this->context('key-16', '{"a":1}', 'https://agent-a.example/profile'), 201, 'unused');

        self::assertNull($first->response->headers['Idempotency-Replay'] ?? null);
        self::assertSame('1', $replay->response->headers['Idempotency-Replay']);
        self::assertSame('application/json', $replay->response->headers['Content-Type']);
    }

    #[Test]
    public function aBlankHeaderFallsBackToTheKeyTheTransportCarries(): void
    {
        $context = $this->context('  ', '{"a":1}', 'https://agent-a.example/profile')->withAttribute(RequestContext::ATTR_IDEMPOTENCY_KEY, 'meta-key');
        $this->process($context, 200, '{"id":"chk_1"}');
        $replay = $this->process($context, 200, 'unused');

        self::assertSame('{"id":"chk_1"}', $replay->response->body);
        self::assertSame(1, $this->executions);
    }

    #[Test]
    public function aBlankHeaderWithoutATransportKeyIsNoKeyAtAll(): void
    {
        $this->process($this->context(' ', '{"a":1}', 'https://agent-a.example/profile'), 200, '{"n":1}');
        $second = $this->process($this->context(' ', '{"a":1}', 'https://agent-a.example/profile'), 200, '{"n":2}');

        self::assertSame('{"n":2}', $second->response->body);
        self::assertSame([], $this->repository->records);
    }

    #[Test]
    public function aHeaderKeyIsTrimmed(): void
    {
        $this->process($this->context(' key-17 ', '{"a":1}', 'https://agent-a.example/profile'), 200, '{"id":"chk_1"}');
        $replay = $this->process($this->context('key-17', '{"a":1}', 'https://agent-a.example/profile'), 200, 'unused');

        self::assertSame('{"id":"chk_1"}', $replay->response->body);
    }

    #[Test]
    public function anMcpRetryUnderAFreshRequestIdReplaysUnderTheRetrysId(): void
    {
        $call = '"method":"tools/call","params":{"name":"create_checkout","arguments":{"meta":{"idempotency-key":"k"},"checkout":{"line_items":[]}}}';
        $this->process($this->jsonRpc(Transport::Mcp, '{"jsonrpc":"2.0","id":1,' . $call . '}', 1), 200, '{"jsonrpc":"2.0","id":1,"result":{"structuredContent":{"id":"chk_1"}}}');
        $replay = $this->process($this->jsonRpc(Transport::Mcp, '{"jsonrpc":"2.0","id":"retry-2",' . $call . '}', 'retry-2'), 200, 'unused');

        self::assertSame('{"jsonrpc":"2.0","id":"retry-2","result":{"structuredContent":{"id":"chk_1"}}}', $replay->response->body);
        self::assertSame('1', $replay->response->headers['Idempotency-Replay']);
        self::assertSame(1, $this->executions);
    }

    #[Test]
    public function anMcpRetryWhoseMetaDiffersIsStillTheSameCall(): void
    {
        $this->process($this->jsonRpc(Transport::Mcp, '{"jsonrpc":"2.0","id":1,"method":"tools/call","params":{"name":"create_checkout","arguments":{"meta":{"idempotency-key":"k","ucp-agent":{"profile":"a"}},"checkout":{"x":1,"y":2}}}}', 1), 200, '{"jsonrpc":"2.0","id":1,"result":{}}');
        $replay = $this->process($this->jsonRpc(Transport::Mcp, '{"params":{"arguments":{"checkout":{"y":2,"x":1},"meta":{"idempotency-key":"k"}},"name":"create_checkout"},"method":"tools/call","id":2,"jsonrpc":"2.0"}', 2), 200, 'unused');

        self::assertSame('{"jsonrpc":"2.0","id":2,"result":{}}', $replay->response->body);
    }

    #[Test]
    public function anMcpRetryWithDifferentArgumentsIsAConflict(): void
    {
        $this->process($this->jsonRpc(Transport::Mcp, '{"jsonrpc":"2.0","id":1,"method":"tools/call","params":{"name":"create_checkout","arguments":{"checkout":{"x":1}}}}', 1), 200, '{"jsonrpc":"2.0","id":1,"result":{}}');

        $this->expectConflict();
        $this->process($this->jsonRpc(Transport::Mcp, '{"jsonrpc":"2.0","id":2,"method":"tools/call","params":{"name":"create_checkout","arguments":{"checkout":{"x":2}}}}', 2), 200, 'unused');
    }

    #[Test]
    public function anA2aRetryReplaysUnderTheRetrysId(): void
    {
        $message = '"method":"message/send","params":{"message":{"messageId":"m-1","parts":[]}}';
        $this->process($this->jsonRpc(Transport::A2a, '{"jsonrpc":"2.0","id":1,' . $message . '}', 1), 200, '{"jsonrpc":"2.0","id":1,"result":{"kind":"message"}}');
        $replay = $this->process($this->jsonRpc(Transport::A2a, '{"jsonrpc":"2.0","id":7,' . $message . '}', 7), 200, 'unused');

        self::assertSame('{"jsonrpc":"2.0","id":7,"result":{"kind":"message"}}', $replay->response->body);
    }

    #[Test]
    public function aRestRetryIsFingerprintedByItsExactBytes(): void
    {
        $this->process($this->context('key-18', '{"a":1,"b":2}', 'https://agent-a.example/profile'), 200, '{}');

        $this->expectConflict();
        $this->process($this->context('key-18', '{"b":2,"a":1}', 'https://agent-a.example/profile'), 200, 'unused');
    }

    #[Test]
    public function aJsonRpcBodyThatIsNotAnObjectIsFingerprintedByItsBytes(): void
    {
        $this->process($this->jsonRpc(Transport::Mcp, '[1]', 1), 200, '[]');
        $replay = $this->process($this->jsonRpc(Transport::Mcp, '[1]', 2), 200, 'unused');

        self::assertSame('[]', $replay->response->body);
    }

    #[Test]
    public function aJsonRpcCallIsFingerprintedByItsMethodAndParamsWithoutMeta(): void
    {
        $this->process($this->jsonRpc(Transport::Mcp, '{"jsonrpc":"2.0","id":1,"method":"tools/call","params":{"name":"create_checkout","arguments":{"meta":{"idempotency-key":"k"},"checkout":{"b":1,"a":2}}}}', 1), 200, '{}');

        $record = array_values($this->repository->records)[0];
        self::assertSame(hash('sha256', '{"method":"tools/call","params":{"arguments":{"checkout":{"a":2,"b":1}},"name":"create_checkout"}}'), $record->fingerprint);
    }

    #[Test]
    public function anA2aMessageIsFingerprintedWithItsParamsAsSent(): void
    {
        $this->process($this->jsonRpc(Transport::A2a, '{"jsonrpc":"2.0","id":1,"method":"message/send","params":{"message":{"messageId":"m-1"}}}', 1), 200, '{}');

        $record = array_values($this->repository->records)[0];
        self::assertSame(hash('sha256', '{"method":"message/send","params":{"message":{"messageId":"m-1"}}}'), $record->fingerprint);
    }

    #[Test]
    public function theKeyIsScopedToTheOperationAndTheResourceItAddresses(): void
    {
        $this->operation = 'complete_checkout';
        $this->resourceId = 'chk_1';
        $this->process($this->context('key-19', '{}', 'https://agent-a.example/profile'), 200, '{}');

        self::assertSame('complete_checkout:chk_1', array_values($this->repository->records)[0]->key->operation);
    }

    #[Test]
    public function aKeyOfExactly255CharactersIsAccepted(): void
    {
        $response = $this->process($this->context(str_repeat('k', 255), '{}', 'https://agent-a.example/profile'), 200, '{"ok":true}');

        self::assertSame('{"ok":true}', $response->response->body);
        self::assertCount(1, $this->repository->records);
    }

    private function jsonRpc(Transport $transport, string $body, string|int $id): RequestContext
    {
        return (new RequestContext($transport, new HttpRequest('POST', 'https://shop.example/ucp/mcp', [], [], $body), RuntimeConfig::builder('https://shop.example')->build(), 'req-1'))
            ->withAttribute(RequestContext::ATTR_IDEMPOTENCY_KEY, 'k')
            ->withAttribute(RequestContext::ATTR_JSON_RPC_ID, $id);
    }

    private function process(RequestContext $context, int $status, string $body): TransportResponse
    {
        return $this->stage->process($context, function () use ($status, $body): TransportResponse {
            ++$this->executions;

            return $this->respond($status, $body);
        });
    }

    private function respond(int $status, string $body): TransportResponse
    {
        return new TransportResponse(Transport::Rest, new HttpResponse($status, ['Content-Type' => 'application/json'], $body));
    }

    private function context(?string $key, string $body, ?string $profileUri, ?RuntimeConfig $config = null): RequestContext
    {
        $context = new RequestContext(
            Transport::Rest,
            new HttpRequest('POST', 'https://shop.example/ucp/checkout-sessions', $key !== null ? ['Idempotency-Key' => $key] : [], [], $body),
            $config ?? RuntimeConfig::builder('https://shop.example')->build(),
            'req-1',
        );

        return $profileUri !== null ? $context->withAttribute(RequestContext::ATTR_PLATFORM_PROFILE, new PlatformProfile($profileUri, '2026-08-25')) : $context;
    }

    private function expectConflict(): void
    {
        $this->expectExceptionObject(new UcpProtocolException(ProtocolErrorCode::IdempotencyConflict));
    }
}

/**
 * Smaller than mock callbacks for the five repository methods the stage drives.
 */
final class InMemoryIdempotencyRepository implements IdempotencyRepositoryInterface
{
    /** @var array<string, IdempotencyRecord> */
    public array $records = [];

    public bool $failing = false;

    public bool $failOnSave = false;

    public function claimPending(IdempotencyKey $key, string $fingerprint, ?string $tenantId = null): bool
    {
        $this->guard();
        $id = $this->id($key);

        if (isset($this->records[$id])) {
            return false;
        }

        $this->records[$id] = new IdempotencyRecord($key, $fingerprint, \Ucp\Sdk\Repository\Record\IdempotencyStatus::InFlight);

        return true;
    }

    public function find(IdempotencyKey $key, ?string $tenantId = null): ?IdempotencyRecord
    {
        $this->guard();

        return $this->records[$this->id($key)] ?? null;
    }

    public function save(IdempotencyRecord $record, ?string $tenantId = null): void
    {
        if ($this->failOnSave) {
            throw new \RuntimeException('disk full');
        }

        $this->records[$this->id($record->key)] = $record;
    }

    public function delete(IdempotencyKey $key, ?string $tenantId = null): void
    {
        unset($this->records[$this->id($key)]);
    }

    public function purgeExpired(int $olderThanUnixTimestamp): void
    {
    }

    private function guard(): void
    {
        if ($this->failing) {
            throw new \RuntimeException('database down');
        }
    }

    private function id(IdempotencyKey $key): string
    {
        return $key->agentProfileHash . '|' . $key->operation . '|' . $key->key;
    }
}
