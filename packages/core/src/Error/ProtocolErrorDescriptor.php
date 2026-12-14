<?php

declare(strict_types=1);

namespace Ucp\Sdk\Error;

/**
 * How one UCP error code is carried on each transport.
 *
 * `$jsonRpcCode` is null for business outcomes: they travel as a JSON-RPC `result`, never as an
 * `error`. `$httpStatus` is 200 for them. `$retryAfterSeconds` is set for refusals the caller may
 * repeat (`Retry-After` on REST, `error.data.retry_after` on JSON-RPC).
 */
final class ProtocolErrorDescriptor
{
    public function __construct(
        public readonly string $ucpCode,
        public readonly int $httpStatus,
        public readonly ?int $jsonRpcCode,
        public readonly MessageSeverity $severity,
        public readonly bool $isBusinessOutcome,
        public readonly string $defaultContent,
        public readonly ?int $retryAfterSeconds = null,
    ) {
        if ($httpStatus < 100 || $httpStatus > 599) {
            throw new \InvalidArgumentException(sprintf('"%d" is not an HTTP status.', $httpStatus));
        }

        if ($isBusinessOutcome && $jsonRpcCode !== null) {
            throw new \InvalidArgumentException('A business outcome is a JSON-RPC result and has no JSON-RPC error code.');
        }

        if (! $isBusinessOutcome && $jsonRpcCode === null) {
            throw new \InvalidArgumentException('A transport error needs a JSON-RPC error code.');
        }

        if ($retryAfterSeconds !== null && $retryAfterSeconds < 0) {
            throw new \InvalidArgumentException('retryAfterSeconds must not be negative.');
        }
    }

    /**
     * The same code refused for now rather than for good. Codes that already are 429 or 503 keep
     * their status and gain the retry hint; any other becomes HTTP 503 with a JSON-RPC server error.
     */
    public function withRetryAfter(int $seconds): self
    {
        if ($this->httpStatus === 429 || $this->httpStatus === 503) {
            return new self($this->ucpCode, $this->httpStatus, $this->jsonRpcCode, $this->severity, false, $this->defaultContent, $seconds);
        }

        return new self($this->ucpCode, 503, -32000, MessageSeverity::Recoverable, false, $this->defaultContent, $seconds);
    }
}
