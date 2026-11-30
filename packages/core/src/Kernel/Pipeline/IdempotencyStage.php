<?php

declare(strict_types=1);

namespace Ucp\Sdk\Kernel\Pipeline;

use Ucp\Sdk\Domain\Http\HttpResponse;
use Ucp\Sdk\Domain\Http\TransportResponse;
use Ucp\Sdk\Domain\Profile\PlatformProfile;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Kernel\Operation\OperationCall;
use Ucp\Sdk\Kernel\Operation\OperationRegistry;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Repository\IdempotencyRepositoryInterface;
use Ucp\Sdk\Repository\Record\IdempotencyKey;
use Ucp\Sdk\Repository\Record\IdempotencyRecord;
use Ucp\Sdk\Repository\Record\IdempotencyStatus;

/**
 * Makes mutating operations safe to retry (spec: `idempotency` in the checkout REST and MCP
 * bindings, and the signatures page).
 *
 * The key is unique per calling platform and per operation. The fingerprint is the SHA-256 of the
 * raw request body, as the spec defines it, so two requests that differ in any byte are different
 * requests. A retry that matches replays the stored response bytes unchanged, status included,
 * without running the operation again; one that does not match is `idempotency_conflict` (409).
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
    private const MAX_KEY_LENGTH = 255;
    private const ANONYMOUS_SCOPE = 'anonymous';

    public function __construct(
        private readonly IdempotencyRepositoryInterface $repository,
        private readonly OperationDispatchStage $dispatch,
        private readonly OperationRegistry $operations,
    ) {
    }

    public function order(): int
    {
        return StageOrder::IDEMPOTENCY;
    }

    public function process(RequestContext $context, \Closure $next): TransportResponse
    {
        $call = $this->dispatch->binding($context->transport)?->resolve($context);
        $definition = $call instanceof OperationCall ? $this->operations->get($call->operation) : null;

        if ($call === null || $definition === null || ! $definition->idempotent) {
            return $next($context);
        }

        $rawKey = $context->header(self::HEADER) ?? $context->attribute(RequestContext::ATTR_IDEMPOTENCY_KEY);

        if (! is_string($rawKey) || $rawKey === '') {
            if ($context->config->idempotency->required) {
                throw new UcpProtocolException(ProtocolErrorCode::InvalidRequest, 'The Idempotency-Key header is required for this operation.');
            }

            return $next($context);
        }

        if (strlen($rawKey) > self::MAX_KEY_LENGTH) {
            throw new UcpProtocolException(ProtocolErrorCode::InvalidRequest, 'The Idempotency-Key is longer than 255 characters.');
        }

        $key = new IdempotencyKey($this->scope($context), $call->operation . ($call->resourceId !== null ? ':' . $call->resourceId : ''), $rawKey);
        $fingerprint = hash('sha256', $context->request->body);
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

    private function scope(RequestContext $context): string
    {
        $profile = $context->attribute(RequestContext::ATTR_PLATFORM_PROFILE);

        return $profile instanceof PlatformProfile ? $profile->scopeHash() : hash('sha256', self::ANONYMOUS_SCOPE);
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

        return new TransportResponse($context->transport, new HttpResponse($existing->statusCode, ['Content-Type' => 'application/json'], $existing->responseBody));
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
