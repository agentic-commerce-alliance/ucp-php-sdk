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
        $requestId = bin2hex(random_bytes(8));

        try {
            $http = $request->request;
            $public = new HttpRequest($http->method, $this->uris->resolve($http), $http->headers, $http->query, $http->body);
            $context = new RequestContext($request->transport, $public, $this->configs->resolve($http), $requestId, $request->routeVersion, null, $operationName);
        } catch (\Throwable $failure) {
            return new TransportResponse($request->transport, $this->renderFailure($failure, $request->transport, null, $requestId));
        }

        return $this->run(0, $context);
    }

    private function run(int $position, RequestContext $context): TransportResponse
    {
        try {
            if (! isset($this->stages[$position])) {
                throw new UcpProtocolException(ProtocolErrorCode::EndpointNotFound);
            }

            return $this->stages[$position]->process($context, fn (RequestContext $next): TransportResponse => $this->run($position + 1, $next));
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
