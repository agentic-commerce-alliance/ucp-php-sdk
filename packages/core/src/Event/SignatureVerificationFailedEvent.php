<?php

declare(strict_types=1);

namespace Ucp\Sdk\Event;

/**
 * A request signature failed verification. Dispatched for every failure, including those a
 * non-strict policy lets through.
 */
final readonly class SignatureVerificationFailedEvent
{
    public function __construct(
        public string $errorCode,
        public string $reason,
        public ?string $keyId,
        public string $requestId,
    ) {
    }
}
