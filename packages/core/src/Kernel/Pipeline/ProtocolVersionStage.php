<?php

declare(strict_types=1);

namespace Ucp\Sdk\Kernel\Pipeline;

use Ucp\Sdk\Domain\Http\TransportResponse;
use Ucp\Sdk\Enum\VersionNegotiationOutcome;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Event\VersionNegotiationObservedEvent;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Protocol\ProtocolPackRegistry;
use Ucp\Sdk\Service\EventDispatcherInterface;

/**
 * Binds the request to the protocol pack its route names (or the primary version where the route
 * names none). A route whose version this installation does not serve does not exist: it is a 404.
 */
final class ProtocolVersionStage implements PipelineStageInterface
{
    public function __construct(
        private readonly ProtocolPackRegistry $packs,
        private readonly EventDispatcherInterface $events,
    ) {
    }

    public function order(): int
    {
        return StageOrder::PROTOCOL_VERSION;
    }

    public function process(RequestContext $context, \Closure $next): TransportResponse
    {
        $protocol = $context->config->protocol;
        $version = $context->routeVersion ?? $protocol->primaryVersion;

        if (! $protocol->serves($version)) {
            $this->events->dispatch(new VersionNegotiationObservedEvent($version->value, $protocol->primaryVersion->value, VersionNegotiationOutcome::Rejected, $context->requestId));

            throw new UcpProtocolException(ProtocolErrorCode::EndpointNotFound);
        }

        return $next($context->withPack($this->packs->get($version)));
    }
}
