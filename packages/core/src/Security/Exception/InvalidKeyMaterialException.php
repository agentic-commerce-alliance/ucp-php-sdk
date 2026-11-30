<?php

declare(strict_types=1);

namespace Ucp\Sdk\Security\Exception;

/**
 * Key material this deployment holds is unusable. It is a server-side fault, not a peer error.
 */
final class InvalidKeyMaterialException extends SecurityException
{
    public function ucpErrorCode(): string
    {
        return 'internal_error';
    }

    public function httpStatus(): int
    {
        return 500;
    }
}
