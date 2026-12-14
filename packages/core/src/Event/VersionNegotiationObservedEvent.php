<?php

declare(strict_types=1);

namespace Ucp\Sdk\Event;

use Ucp\Sdk\Enum\VersionNegotiationOutcome;

/**
 * A request named a protocol version and the SDK accepted or refused it.
 */
final class VersionNegotiationObservedEvent
{
    public function __construct(
        public readonly string $requestedVersion,
        public readonly string $servedVersion,
        public readonly VersionNegotiationOutcome $outcome,
        public readonly string $requestId,
    ) {
    }
}
