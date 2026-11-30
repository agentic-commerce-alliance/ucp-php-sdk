<?php

declare(strict_types=1);

namespace Ucp\Sdk\Security\Exception;

/**
 * The request carries no `Signature` or `Signature-Input` header and the policy requires one.
 */
final class MissingSignatureException extends SecurityException
{
    public function ucpErrorCode(): string
    {
        return 'signature_missing';
    }

    public function httpStatus(): int
    {
        return 401;
    }
}
