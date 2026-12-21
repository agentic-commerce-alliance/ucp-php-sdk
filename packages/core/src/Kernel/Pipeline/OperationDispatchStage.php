<?php

declare(strict_types=1);

namespace Ucp\Sdk\Kernel\Pipeline;

use Ucp\Sdk\Domain\Http\HttpResponse;
use Ucp\Sdk\Domain\Http\TransportResponse;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpResponseStatus;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Kernel\Operation\DirectReplyBindingInterface;
use Ucp\Sdk\Kernel\Operation\OperationCall;
use Ucp\Sdk\Kernel\Operation\OperationResult;
use Ucp\Sdk\Kernel\Operation\TransportBindingInterface;
use Ucp\Sdk\Kernel\Operation\UcpOperationBus;
use Ucp\Sdk\Kernel\RequestContext;

/**
 * The last stage: the transport's binding names the operation, the bus runs it, the binding
 * renders the result. It is the only stage that touches capability modules.
 */
final class OperationDispatchStage implements PipelineStageInterface, BusinessOutcomeRendererInterface
{
    /**
     * @var array<string, TransportBindingInterface>
     */
    private array $bindings = [];

    /**
     * @param iterable<TransportBindingInterface> $bindings
     */
    public function __construct(
        private readonly UcpOperationBus $bus,
        iterable $bindings,
    ) {
        foreach ($bindings as $binding) {
            $this->bindings[$binding->transport()->value] = $binding;
        }
    }

    public function order(): int
    {
        return StageOrder::DISPATCH;
    }

    public function binding(Transport $transport): ?TransportBindingInterface
    {
        return $this->bindings[$transport->value] ?? null;
    }

    /**
     * What the request asks for: the binding's own answer, or the operation it names. Null when no
     * binding serves the transport.
     *
     * An operation this request may not run (another protocol version, or excluded by
     * `enabledCapabilities`) is refused here with `endpoint_not_found`, so the stages after
     * resolution never negotiate or deduplicate it.
     */
    public function interpret(RequestContext $context): HttpResponse|OperationCall|null
    {
        $binding = $this->binding($context->transport);

        if ($binding === null) {
            return null;
        }

        $reply = $binding instanceof DirectReplyBindingInterface ? $binding->directReply($context) : null;

        if ($reply !== null) {
            return $reply;
        }

        $call = $binding->resolve($context);
        $this->bus->served($call, $context);

        return $call;
    }

    /**
     * The operation this request names, for the stages that run before dispatch: the one
     * {@see OperationResolutionStage} resolved, or resolved now in a pipeline without that stage.
     * Null when no binding serves the transport or the binding answers the request itself: then
     * no operation runs, so there is nothing to negotiate or deduplicate.
     */
    public function resolve(RequestContext $context): ?OperationCall
    {
        $resolved = $context->attribute(RequestContext::ATTR_OPERATION_CALL) ?? $this->interpret($context);

        return $resolved instanceof OperationCall ? $resolved : null;
    }

    public function process(RequestContext $context, \Closure $next): TransportResponse
    {
        $binding = $this->binding($context->transport) ?? throw new UcpProtocolException(ProtocolErrorCode::EndpointNotFound);
        $call = $context->attribute(RequestContext::ATTR_OPERATION_CALL) ?? $this->interpret($context);

        if ($call instanceof HttpResponse) {
            return new TransportResponse($context->transport, $call);
        }

        if (! $call instanceof OperationCall) {
            throw new UcpProtocolException(ProtocolErrorCode::EndpointNotFound);
        }

        $result = $this->bus->execute($call, $context->withOperationName($call->operation));

        return new TransportResponse($context->transport, $binding->render($context, $result));
    }

    /**
     * A business outcome a stage raised, rendered the way the request's transport renders any
     * result: a REST body, an MCP tool result, an A2A agent message. Null when no binding serves
     * the transport.
     */
    public function renderBusinessOutcome(RequestContext $context, array $envelope): ?HttpResponse
    {
        return $this->binding($context->transport)?->render($context, new OperationResult(null, $envelope, 200, UcpResponseStatus::Error));
    }
}
