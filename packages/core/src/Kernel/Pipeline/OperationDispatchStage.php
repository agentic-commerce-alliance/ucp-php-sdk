<?php

declare(strict_types=1);

namespace Ucp\Sdk\Kernel\Pipeline;

use Ucp\Sdk\Domain\Http\TransportResponse;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Kernel\Operation\DirectReplyBindingInterface;
use Ucp\Sdk\Kernel\Operation\OperationCall;
use Ucp\Sdk\Kernel\Operation\TransportBindingInterface;
use Ucp\Sdk\Kernel\Operation\UcpOperationBus;
use Ucp\Sdk\Kernel\RequestContext;

/**
 * The last stage: the transport's binding names the operation, the bus runs it, the binding
 * renders the result. It is the only stage that touches capability modules.
 */
final class OperationDispatchStage implements PipelineStageInterface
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
     * The operation this request names, for the stages that run before dispatch. Null when no
     * binding serves the transport or the binding answers the request itself: then no operation
     * runs, so there is nothing to negotiate or deduplicate, and resolving would refuse a request
     * this stage is about to answer.
     *
     * An operation this request may not run (another protocol version, or excluded by
     * `enabledCapabilities`) is refused here with `endpoint_not_found`, so the earlier stages never
     * negotiate or deduplicate it.
     */
    public function resolve(RequestContext $context): ?OperationCall
    {
        $binding = $this->binding($context->transport);

        if ($binding === null || ($binding instanceof DirectReplyBindingInterface && $binding->directReply($context) !== null)) {
            return null;
        }

        $call = $binding->resolve($context);
        $this->bus->served($call, $context);

        return $call;
    }

    public function process(RequestContext $context, \Closure $next): TransportResponse
    {
        $binding = $this->binding($context->transport) ?? throw new UcpProtocolException(ProtocolErrorCode::EndpointNotFound);
        $reply = $binding instanceof DirectReplyBindingInterface ? $binding->directReply($context) : null;

        if ($reply !== null) {
            return new TransportResponse($context->transport, $reply);
        }

        $call = $binding->resolve($context);
        $result = $this->bus->execute($call, $context->withOperationName($call->operation));

        return new TransportResponse($context->transport, $binding->render($context, $result));
    }
}
