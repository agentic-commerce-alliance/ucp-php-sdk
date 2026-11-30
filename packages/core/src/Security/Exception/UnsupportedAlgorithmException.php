<?php

declare(strict_types=1);

namespace Ucp\Sdk\Security\Exception;

/**
 * The signature or its key uses an algorithm this implementation does not support.
 */
final class UnsupportedAlgorithmException extends SecurityException
{
    public function ucpErrorCode(): string
    {
        return 'algorithm_unsupported';
    }

    public function httpStatus(): int
    {
        return 400;
    }
}
