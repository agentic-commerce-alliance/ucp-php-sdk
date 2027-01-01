<?php

declare(strict_types=1);

namespace Ucp\Sdk\Kernel\Pipeline;

use Ucp\Sdk\Domain\Http\HttpResponse;
use Ucp\Sdk\Domain\Http\TransportResponse;
use Ucp\Sdk\Kernel\RequestContext;

/**
 * Reads which operation the request names, once, and hands it to every later stage as
 * {@see RequestContext::ATTR_OPERATION_CALL}. Idempotency, negotiation and dispatch all need it;
 * resolving it in each of them decoded the same body three times.
 *
 * A request the transport's binding answers itself (an A2A message with text and no action) is
 * answered here, so no later stage sees it. Neither does a transport with no binding: dispatch
 * refuses that one.
 */
final class OperationResolutionStage implements PipelineStageInterface
{
    public function __construct(
        private readonly OperationDispatchStage $dispatch,
    ) {
    }

    public function order(): int
    {
        return StageOrder::RESOLUTION;
    }

    public function process(RequestContext $context, \Closure $next): TransportResponse
    {
        $resolved = $this->dispatch->interpret($context);

        if ($resolved instanceof HttpResponse) {
            return new TransportResponse($context->transport, $resolved);
        }

        return $next($resolved !== null ? $context->withAttribute(RequestContext::ATTR_OPERATION_CALL, $resolved) : $context);
    }
}
