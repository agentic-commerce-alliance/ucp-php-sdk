<?php

declare(strict_types=1);

namespace Ucp\Sdk\Kernel\Pipeline;

use Ucp\Sdk\Domain\Common\JsonObject;
use Ucp\Sdk\Domain\Http\TransportResponse;
use Ucp\Sdk\Domain\Profile\PlatformProfile;
use Ucp\Sdk\Enum\UcpCapability;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Kernel\Operation\OperationRegistry;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Service\CapabilityNegotiatorInterface;
use Ucp\Sdk\Service\ProfileBuilderInterface;

/**
 * Intersects what this business serves with what the calling platform declared, and hands the
 * result to the response: `ucp.capabilities` carries the negotiated versions and
 * `ucp.payment_handlers` the handlers both sides share.
 *
 * An operation whose own capability did not survive the intersection is
 * `capabilities_incompatible`, a business outcome the kernel renders as HTTP 200 with
 * `ucp.status = "error"` (overview, "Capability Negotiation").
 */
final class CapabilityNegotiationStage implements PipelineStageInterface
{
    public function __construct(
        private readonly ProfileBuilderInterface $profiles,
        private readonly CapabilityNegotiatorInterface $negotiator,
        private readonly OperationDispatchStage $dispatch,
        private readonly OperationRegistry $operations,
    ) {
    }

    public function order(): int
    {
        return StageOrder::NEGOTIATION;
    }

    public function process(RequestContext $context, \Closure $next): TransportResponse
    {
        $call = $this->dispatch->binding($context->transport)?->resolve($context);
        $definition = $call !== null ? $this->operations->get($call->operation) : null;

        if ($definition === null) {
            return $next($context);
        }

        $platform = $context->attribute(RequestContext::ATTR_PLATFORM_PROFILE);

        if (! $platform instanceof PlatformProfile) {
            throw new \LogicException('Capability negotiation needs the platform profile; the agent-profile stage must run first.');
        }

        $pack = $context->requirePack();
        $result = $this->negotiator->negotiate($this->profiles->build($context->config, $pack), $platform);

        $known = UcpCapability::tryFrom($definition->capability);
        $root = $known !== null ? $pack->mapCapabilityName($known) : $definition->capability;

        if (! $result->has($root)) {
            throw new UcpProtocolException(
                ProtocolErrorCode::CapabilitiesIncompatible,
                sprintf('The platform and this business share no version of "%s".', $root),
                null,
                null,
                [],
            );
        }

        $handlers = [];

        foreach ($result->paymentHandlers as $name => $entries) {
            foreach ($entries as $entry) {
                $handlers[$name][] = $entry->toArray();
            }
        }

        return $next(
            $context
                ->withAttribute(RequestContext::ATTR_NEGOTIATED_CAPABILITIES, new JsonObject($result->responseCapabilities($root)))
                ->withAttribute(RequestContext::ATTR_PAYMENT_HANDLERS, new JsonObject($handlers)),
        );
    }
}
