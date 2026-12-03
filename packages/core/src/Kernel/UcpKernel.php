<?php

declare(strict_types=1);

namespace Ucp\Sdk\Kernel;

use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Domain\Http\HttpResponse;
use Ucp\Sdk\Domain\Http\TransportRequest;
use Ucp\Sdk\Domain\Http\TransportResponse;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Error\JsonRpcErrorRenderer;
use Ucp\Sdk\Error\ProtocolError;
use Ucp\Sdk\Error\ProtocolErrorCatalog;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\RestErrorRenderer;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Internal\Json;
use Ucp\Sdk\Kernel\Pipeline\BusinessOutcomeRendererInterface;
use Ucp\Sdk\Kernel\Pipeline\PipelineStageInterface;
use Ucp\Sdk\Kernel\Pipeline\StageOrder;
use Ucp\Sdk\Service\DiagnosticLoggerInterface;
use Ucp\Sdk\Service\PublicRequestUriResolverInterface;
use Ucp\Sdk\Service\RuntimeConfigResolverInterface;

/**
 * The one entry point every transport adapter calls: resolve the public URI and the runtime
 * configuration, then run the request through the ordered pipeline stages.
 *
 * The kernel knows no stage by name. Stages arrive as an iterable and are sorted by `order()`, so
 * a slice adds signature verification, idempotency or negotiation by registering a stage. Each
 * stage boundary renders whatever is thrown below it, so an outer stage always receives a response.
 * A business outcome is rendered by the first stage that renders business outcomes for the
 * transport ({@see BusinessOutcomeRendererInterface}), so it has the same framing as one the
 * operation returned.
 */
final class UcpKernel
{
    /**
     * @var list<PipelineStageInterface>
     */
    private readonly array $stages;

    /**
     * @param iterable<PipelineStageInterface> $stages
     */
    public function __construct(
        iterable $stages,
        private readonly PublicRequestUriResolverInterface $uris,
        private readonly RuntimeConfigResolverInterface $configs,
        private readonly ResponseEnvelopeAssembler $envelopes,
        private readonly RestErrorRenderer $restErrors,
        private readonly JsonRpcErrorRenderer $jsonRpcErrors,
        private readonly DiagnosticLoggerInterface $logger,
    ) {
        $sorted = [...$stages];
        usort($sorted, static fn (PipelineStageInterface $a, PipelineStageInterface $b): int => $a->order() <=> $b->order());

        $this->stages = $sorted;
    }

    public function handle(TransportRequest $request, ?string $operationName = null): TransportResponse
    {
        return $this->start($request, $operationName, \PHP_INT_MAX, static function (): TransportResponse {
            throw new UcpProtocolException(ProtocolErrorCode::EndpointNotFound);
        });
    }

    /**
     * Runs a request through the stages up to and including signature verification, and no further:
     * no operation is resolved, no idempotency key is spent and nothing is dispatched.
     *
     * For a message the host answers itself, such as an MCP session method (`initialize`,
     * `tools/list`, notifications), which is not a UCP operation and so never reaches
     * {@see handle()}. Platforms sign every request (`signatures.md`, "When Signatures Apply"), and
     * this applies the same transport availability, body-size limit, JSON-RPC framing, version
     * check, agent profile and {@see \Ucp\Sdk\Enum\SignaturePolicy} to it that an operation gets.
     *
     * Call it only for messages that do not also go through {@see handle()}: both verify the
     * signature, and a nonce the first consumed is a replay to the second.
     *
     * A stage ordered before the signature stage sees `204 No Content` from its `$next` when the
     * request passed.
     *
     * @return TransportResponse|null null when the request passed every stage; otherwise the
     *                                response the refusing stage rendered, ready to send
     */
    public function authenticate(TransportRequest $request): ?TransportResponse
    {
        $passed = false;

        $response = $this->start($request, null, StageOrder::SIGNATURE, static function () use ($request, &$passed): TransportResponse {
            $passed = true;

            return new TransportResponse($request->transport, new HttpResponse(204));
        });

        return $passed ? null : $response;
    }

    /**
     * @param int                                          $lastOrder the order of the last stage to run
     * @param \Closure(RequestContext): TransportResponse $terminal  answers once every stage up to $lastOrder has called next
     */
    private function start(TransportRequest $request, ?string $operationName, int $lastOrder, \Closure $terminal): TransportResponse
    {
        $requestId = bin2hex(random_bytes(8));

        try {
            $http = $request->request;
            $public = new HttpRequest($http->method, $this->uris->resolve($http), $http->headers, $http->query, $http->body);
            $context = new RequestContext($request->transport, $public, $this->configs->resolve($http), $requestId, $request->routeVersion, null, $operationName);
        } catch (\Throwable $failure) {
            return new TransportResponse($request->transport, $this->renderFailure($failure, $request->transport, null, $requestId));
        }

        return $this->run(0, $lastOrder, $context, $terminal);
    }

    /**
     * @param \Closure(RequestContext): TransportResponse $terminal
     */
    private function run(int $position, int $lastOrder, RequestContext $context, \Closure $terminal): TransportResponse
    {
        try {
            $stage = $this->stages[$position] ?? null;

            if ($stage === null || $stage->order() > $lastOrder) {
                return $terminal($context);
            }

            return $stage->process($context, fn (RequestContext $next): TransportResponse => $this->run($position + 1, $lastOrder, $next, $terminal));
        } catch (\Throwable $failure) {
            return new TransportResponse($context->transport, $this->renderFailure($failure, $context->transport, $context, $context->requestId));
        }
    }

    /**
     * @param RequestContext|null $context null when the failure happened before a context existed
     */
    private function renderFailure(\Throwable $failure, Transport $transport, ?RequestContext $context, string $requestId): HttpResponse
    {
        $error = ProtocolErrorCatalog::resolve($failure);

        if ($error->descriptor->ucpCode === ProtocolErrorCode::InternalError->value) {
            $this->logger->log('error', 'Request failed with an internal error.', ['request_id' => $requestId, 'exception' => $failure]);
        }

        $jsonRpc = $transport === Transport::A2a || $transport === Transport::Mcp;
        $id = $context?->attribute(RequestContext::ATTR_JSON_RPC_ID);
        $id = is_string($id) || is_int($id) ? $id : null;

        if ($error->descriptor->isBusinessOutcome) {
            $envelope = $this->envelopes->assembleError($error, $context?->version() ?? UcpProtocolVersion::current(), $context?->pack, null, $context?->attribute(RequestContext::ATTR_NEGOTIATED_CAPABILITIES));

            return ($context !== null ? $this->renderInTransport($context, $envelope) : null)
                ?? ($jsonRpc ? $this->jsonRpcErrors->renderBusinessOutcome($envelope, $id) : new HttpResponse(200, ['Content-Type' => 'application/json'], Json::encode($envelope)));
        }

        return $this->renderTransportError($error, $jsonRpc, $id);
    }

    /**
     * @param array<array-key, mixed> $envelope
     */
    private function renderInTransport(RequestContext $context, array $envelope): ?HttpResponse
    {
        foreach ($this->stages as $stage) {
            $rendered = $stage instanceof BusinessOutcomeRendererInterface ? $stage->renderBusinessOutcome($context, $envelope) : null;

            if ($rendered !== null) {
                return $rendered;
            }
        }

        return null;
    }

    private function renderTransportError(ProtocolError $error, bool $jsonRpc, string|int|null $id): HttpResponse
    {
        return $jsonRpc ? $this->jsonRpcErrors->render($error, $id) : $this->restErrors->render($error);
    }
}
