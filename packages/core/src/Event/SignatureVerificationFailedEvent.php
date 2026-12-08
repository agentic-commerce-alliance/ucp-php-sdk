<?php

declare(strict_types=1);

namespace Ucp\Sdk\Event;

/**
 * A request signature failed verification. Dispatched for every failure, including those a
 * non-strict policy lets through.
 */
final class SignatureVerificationFailedEvent
{
    public function __construct(
        public readonly string $errorCode,
        public readonly string $reason,
        public readonly ?string $keyId,
        public readonly string $requestId,
    ) {
    }
}
