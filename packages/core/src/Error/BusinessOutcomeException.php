<?php

declare(strict_types=1);

namespace Ucp\Sdk\Error;

/**
 * A business rule refused the operation with a capability-defined code (`out_of_stock`,
 * `discount_invalid`, ...). It renders as HTTP 200 with `ucp.status = "error"`.
 *
 * Codes the catalog knows (`not_found`, `capabilities_incompatible`) keep their registered
 * severity; any other code is free-form, as `common/types/error_code.json` allows.
 */
final class BusinessOutcomeException extends \RuntimeException implements UcpErrorCodeProviderInterface
{
    public function __construct(
        public readonly string $errorCode,
        string $content,
        public readonly MessageSeverity $severity = MessageSeverity::Unrecoverable,
        public readonly ?string $path = null,
        public readonly ?string $continueUrl = null,
    ) {
        if (trim($errorCode) === '') {
            throw new \InvalidArgumentException('A business error needs a code.');
        }

        parent::__construct($content);
    }

    public function ucpErrorCode(): string
    {
        return $this->errorCode;
    }
}
