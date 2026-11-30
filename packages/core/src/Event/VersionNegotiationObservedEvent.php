<?php

declare(strict_types=1);

namespace Ucp\Sdk\Event;

use Ucp\Sdk\Enum\VersionNegotiationOutcome;

/**
 * A request named a protocol version and the SDK accepted or refused it.
 */
final readonly class VersionNegotiationObservedEvent
{
    public function __construct(
        public string $requestedVersion,
        public string $servedVersion,
        public VersionNegotiationOutcome $outcome,
        public string $requestId,
    ) {
    }
}
