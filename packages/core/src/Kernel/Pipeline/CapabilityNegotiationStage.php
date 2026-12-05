<?php

declare(strict_types=1);

namespace Ucp\Sdk\Kernel\Pipeline;

use Ucp\Sdk\Domain\Common\JsonObject;
use Ucp\Sdk\Domain\Http\TransportResponse;
use Ucp\Sdk\Domain\Profile\PlatformProfile;
use Ucp\Sdk\Enum\UcpCapability;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Internal\Profile\DefaultProfileBuilder;
use Ucp\Sdk\Kernel\Operation\OperationRegistry;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Service\CapabilityNegotiatorInterface;
use Ucp\Sdk\Service\ProfileBuilderInterface;

/**
 * Intersects what this business serves with what the calling platform declared, and hands the
 * negotiated versions to the response as `ucp.capabilities`.
 *
 * It leaves `ucp.payment_handlers` alone. The spec's intersection algorithm covers capabilities
 * only; a business advertises its handlers, and a response carries the runtime configuration
 * resolved for that request (`payment_handler.json#/$defs/response_schema`), which the envelope
 * assembler takes from `PaymentHandlerSourceInterface`. Dropping every handler the platform's
 * profile does not list would empty the map for any platform that lists none.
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
        $call = $this->dispatch->resolve($context);
        $definition = $call !== null ? $this->operations->get($call->operation) : null;

        if ($definition === null) {
            return $next($context);
        }

        $platform = $context->attribute(RequestContext::ATTR_PLATFORM_PROFILE);

        if (! $platform instanceof PlatformProfile) {
            throw new \LogicException('Capability negotiation needs the platform profile; the agent-profile stage must run first.');
        }

        $pack = $context->requirePack();
        // The default builder hands out the capabilities alone; a host's own builder is asked for its whole profile.
        $business = $this->profiles instanceof DefaultProfileBuilder
            ? $this->profiles->negotiationProfile($context->config, $pack)
            : $this->profiles->build($context->config, $pack);
        $result = $this->negotiator->negotiate($business, $platform);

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

        return $next(
            $context->withAttribute(RequestContext::ATTR_NEGOTIATED_CAPABILITIES, new JsonObject($result->responseCapabilities($root))),
        );
    }
}
