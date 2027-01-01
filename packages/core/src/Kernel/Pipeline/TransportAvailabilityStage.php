<?php

declare(strict_types=1);

namespace Ucp\Sdk\Kernel\Pipeline;

use Ucp\Sdk\Domain\Http\TransportResponse;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Kernel\RequestContext;

/**
 * A transport that is not enabled does not exist: REST disabled answers 404, not 403, so the
 * endpoint exposes no behaviour at all.
 */
final class TransportAvailabilityStage implements PipelineStageInterface
{
    public function order(): int
    {
        return StageOrder::TRANSPORT_AVAILABILITY;
    }

    public function process(RequestContext $context, \Closure $next): TransportResponse
    {
        if (! $context->config->transport->isEnabled($context->transport)) {
            throw new UcpProtocolException(ProtocolErrorCode::EndpointNotFound);
        }

        return $next($context);
    }
}
