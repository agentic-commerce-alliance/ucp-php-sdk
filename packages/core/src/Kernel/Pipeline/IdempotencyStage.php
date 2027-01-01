<?php

declare(strict_types=1);

namespace Ucp\Sdk\Kernel\Pipeline;

use Ucp\Sdk\Domain\Http\HttpResponse;
use Ucp\Sdk\Domain\Http\TransportResponse;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Internal\Json;
use Ucp\Sdk\Internal\WireJson;
use Ucp\Sdk\Kernel\Operation\OperationCall;
use Ucp\Sdk\Kernel\Operation\OperationDefinition;
use Ucp\Sdk\Kernel\Operation\OperationRegistry;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Repository\IdempotencyRepositoryInterface;
use Ucp\Sdk\Repository\Record\IdempotencyKey;
use Ucp\Sdk\Repository\Record\IdempotencyRecord;
use Ucp\Sdk\Repository\Record\IdempotencyStatus;
use Ucp\Sdk\Security\JcsCanonicalizer;

/**
 * Makes mutating operations safe to retry (spec: `idempotency` in the checkout REST and MCP
 * bindings, and the signatures page).
 *
 * The key is unique per calling platform and per operation. It comes from the `Idempotency-Key`
 * header, else from the attribute a transport sets: `meta["idempotency-key"]` on MCP, the message's
 * `messageId` on A2A ({@see JsonRpcEnvelopeStage}). A blank header counts as no header.
 *
 * On REST the fingerprint is the SHA-256 of the raw request body, as the spec defines it, so two
 * requests that differ in any byte are different requests. On the JSON-RPC transports the body is
 * an envelope whose `id` changes with every retry, so the fingerprint covers the call instead: the
 * method and its params, without the MCP `arguments.meta` that carries the key itself.
 *
 * A retry that matches replays the stored response, status included, with `Idempotency-Replay: 1`
 * and without running the operation again; a JSON-RPC replay answers with the retry's `id`. One
 * that does not match is `idempotency_conflict` (409).
 *
 * Storage failing is not an excuse to run the operation twice: when the claim cannot be made the
 * request fails closed with 503. Server errors are never stored, and a request that fails before
 * it produced a response releases its claim, so the platform may retry it.
 *
 * Response signing runs outside this stage (order 550), so a replayed body is signed afresh for
 * the retry rather than carrying the original signature.
 */
final class IdempotencyStage implements PipelineStageInterface
{
    private const HEADER = 'Idempotency-Key';
    private const REPLAY_HEADER = 'Idempotency-Replay';
    private const MAX_KEY_LENGTH = 255;
    private const ANONYMOUS_SCOPE = 'anonymous';

    public function __construct(
        private readonly IdempotencyRepositoryInterface $repository,
        private readonly OperationDispatchStage $dispatch,
        private readonly OperationRegistry $operations,
        private readonly JcsCanonicalizer $canonicalizer = new JcsCanonicalizer(),
    ) {
    }

    public function order(): int
    {
        return StageOrder::IDEMPOTENCY;
    }

    public function process(RequestContext $context, \Closure $next): TransportResponse
    {
        $call = $this->dispatch->resolve($context);
        $definition = $call instanceof OperationCall ? $this->operations->get($call->operation) : null;

        if ($call === null || $definition === null || ! $definition->idempotent) {
            return $next($context);
        }

        $rawKey = $this->rawKey($context, $definition);

        if ($rawKey === null) {
            return $next($context);
        }

        $key = new IdempotencyKey($this->scope($context), $call->operation . ($call->resourceId !== null ? ':' . $call->resourceId : ''), $rawKey);
        $fingerprint = $this->fingerprint($context);
        $tenant = $context->config->tenantId;

        try {
            $owned = $this->repository->claimPending($key, $fingerprint, $tenant);
            $existing = $owned ? null : $this->repository->find($key, $tenant);
        } catch (\Throwable $failure) {
            throw new UcpProtocolException(ProtocolErrorCode::ServiceUnavailable, 'Idempotency storage is unavailable.', null, null, [], $failure);
        }

        if (! $owned) {
            return $this->replay($context, $existing, $fingerprint);
        }

        return $this->execute($context, $next, $key, $fingerprint);
    }

    /**
     * The key the request carries, or null when it carries none and none is required.
     */
    private function rawKey(RequestContext $context, OperationDefinition $definition): ?string
    {
        $header = trim($context->header(self::HEADER) ?? '');
        $rawKey = $header !== '' ? $header : $context->attribute(RequestContext::ATTR_IDEMPOTENCY_KEY);

        if (! is_string($rawKey) || $rawKey === '') {
            if ($this->keyRequired($context, $definition)) {
                throw new UcpProtocolException(ProtocolErrorCode::InvalidRequest, 'The Idempotency-Key header is required for this operation.');
            }

            return null;
        }

        if (strlen($rawKey) > self::MAX_KEY_LENGTH) {
            throw new UcpProtocolException(ProtocolErrorCode::InvalidRequest, 'The Idempotency-Key is longer than 255 characters.');
        }

        return $rawKey;
    }

    /**
     * `IdempotencyConfig::$required` enforces the key where the transport binding requires it: on
     * every idempotent operation over REST (`Idempotency-Key` is `required` on each write in the
     * pinned `rest.openapi.json`) and A2A (the `messageId` every message carries), but over MCP only
     * on the tools whose `meta` the binding requires it on (`mcp.openrpc.json`; for example
     * `complete_checkout`, not `create_checkout`). Refusing a call the binding allows would make the
     * business non-conformant, which is also why an operation whose key the specification only
     * recommends ({@see OperationDefinition::$idempotencyKeyOptional}) never needs one.
     */
    private function keyRequired(RequestContext $context, OperationDefinition $definition): bool
    {
        if (! $context->config->idempotency->required || $definition->idempotencyKeyOptional) {
            return false;
        }

        return $context->transport !== Transport::Mcp || $definition->mcpRequiresIdempotencyKey;
    }

    private function fingerprint(RequestContext $context): string
    {
        $body = $context->request->body;
        $request = $this->isJsonRpc($context) ? $this->decodeJson($body) : null;

        if (! $request instanceof \stdClass) {
            return hash('sha256', $body);
        }

        $params = $request->params ?? null;

        if ($params instanceof \stdClass && ($params->arguments ?? null) instanceof \stdClass) {
            unset($params->arguments->meta);
        }

        return hash('sha256', $this->canonicalizer->canonicalize(['method' => $request->method ?? null, 'params' => $params]));
    }

    private function scope(RequestContext $context): string
    {
        return $context->platformProfile()?->scopeHash() ?? hash('sha256', self::ANONYMOUS_SCOPE);
    }

    private function replay(RequestContext $context, ?IdempotencyRecord $existing, string $fingerprint): TransportResponse
    {
        if ($existing === null || $existing->fingerprint !== $fingerprint) {
            throw new UcpProtocolException(ProtocolErrorCode::IdempotencyConflict);
        }

        if ($existing->status === IdempotencyStatus::InFlight) {
            throw new UcpProtocolException(ProtocolErrorCode::IdempotencyConflict, 'A request with this Idempotency-Key is still being processed.');
        }

        if (! $existing->replayable || $existing->statusCode === null || $existing->responseBody === null) {
            throw new UcpProtocolException(ProtocolErrorCode::IdempotencyConflict, 'The response to this Idempotency-Key was too large to keep and cannot be replayed.');
        }

        $headers = ['Content-Type' => 'application/json', self::REPLAY_HEADER => '1'];

        return new TransportResponse($context->transport, new HttpResponse($existing->statusCode, $headers, $this->withRetryId($context, $existing->responseBody)));
    }

    /**
     * The stored JSON-RPC response carries the first request's `id`; the retry is answered under
     * its own, or the client cannot match the response to its request.
     */
    private function withRetryId(RequestContext $context, string $body): string
    {
        $response = $this->isJsonRpc($context) ? $this->decodeJson($body) : null;

        if (! $response instanceof \stdClass || ! property_exists($response, 'id')) {
            return $body;
        }

        $response->id = $context->attribute(RequestContext::ATTR_JSON_RPC_ID);

        return Json::encode($response);
    }

    private function isJsonRpc(RequestContext $context): bool
    {
        return $context->transport === Transport::A2a || $context->transport === Transport::Mcp;
    }

    private function decodeJson(string $json): mixed
    {
        try {
            return WireJson::decode($json);
        } catch (\JsonException) {
            return null;
        }
    }

    /**
     * @param \Closure(RequestContext): TransportResponse $next
     */
    private function execute(RequestContext $context, \Closure $next, IdempotencyKey $key, string $fingerprint): TransportResponse
    {
        $tenant = $context->config->tenantId;

        try {
            $response = $next($context);
        } catch (\Throwable $failure) {
            $this->release($key, $tenant);

            throw $failure;
        }

        $http = $response->response;

        if ($http->statusCode >= 500) {
            $this->release($key, $tenant);

            return $response;
        }

        $keep = strlen($http->body) <= $context->config->idempotency->maxStoredResponseBytes;

        try {
            $this->repository->save(new IdempotencyRecord($key, $fingerprint, IdempotencyStatus::Completed, $http->statusCode, $keep ? $http->body : null, $keep), $tenant);
        } catch (\Throwable) {
            // The operation ran and its response is on the way out; the claim expires by itself.
            $this->release($key, $tenant);
        }

        return $response;
    }

    private function release(IdempotencyKey $key, ?string $tenant): void
    {
        try {
            $this->repository->delete($key, $tenant);
        } catch (\Throwable) {
            // An unreleased claim expires by itself.
        }
    }
}
