<?php

declare(strict_types=1);

namespace Ucp\Sdk\Security\Exception;

/**
 * A signature is present but does not verify, is malformed, or fails a freshness rule.
 */
final class SignatureInvalidException extends SecurityException
{
    public function ucpErrorCode(): string
    {
        return 'signature_invalid';
    }

    public function httpStatus(): int
    {
        return 401;
    }
}
