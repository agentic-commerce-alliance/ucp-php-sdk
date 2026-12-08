<?php

declare(strict_types=1);

namespace Ucp\Sdk\Error;

/**
 * Base type for every refusal that maps to a code in `ProtocolErrorCode`.
 *
 * The exception message is the human-readable `content` of the error and is sent to the caller, so
 * it must not carry internals. Leave it empty to use the catalog's default wording.
 */
class UcpProtocolException extends \RuntimeException implements UcpErrorCodeProviderInterface
{
    /**
     * @param list<array{path: string|null, content: string}> $details
     */
    public function __construct(
        public readonly ProtocolErrorCode $errorCode,
        string $message = '',
        public readonly ?string $continueUrl = null,
        public readonly ?int $retryAfterSeconds = null,
        public readonly array $details = [],
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public function ucpErrorCode(): string
    {
        return $this->errorCode->value;
    }
}
