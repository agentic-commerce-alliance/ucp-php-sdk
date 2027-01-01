<?php

declare(strict_types=1);

namespace Ucp\Sdk\Kernel\Pipeline;

use Ucp\Sdk\Enum\VersionNegotiationOutcome;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Event\VersionNegotiationObservedEvent;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Service\EventDispatcherInterface;

/**
 * Checks the version a platform declares in its `UCP-Agent` header against the version the route
 * binds. Used by the agent-profile stage once it has parsed the header; a mismatch is
 * `version_unsupported` (HTTP 422).
 */
final class PlatformVersionGuard
{
    public function __construct(private readonly EventDispatcherInterface $events)
    {
    }

    /**
     * @throws UcpProtocolException on a version this route does not serve
     */
    public function assertPlatformVersion(RequestContext $context, string $declaredVersion): void
    {
        $served = $context->version()->value;
        $accepted = $declaredVersion === $served;

        $this->events->dispatch(new VersionNegotiationObservedEvent(
            $declaredVersion,
            $served,
            $accepted ? VersionNegotiationOutcome::Accepted : VersionNegotiationOutcome::Rejected,
            $context->requestId,
        ));

        if (! $accepted) {
            throw new UcpProtocolException(ProtocolErrorCode::VersionUnsupported, sprintf('Version "%s" is not supported on this endpoint; it serves %s.', $declaredVersion, $served));
        }
    }
}
