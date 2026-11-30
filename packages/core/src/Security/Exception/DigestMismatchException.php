<?php

declare(strict_types=1);

namespace Ucp\Sdk\Security\Exception;

/**
 * The `Content-Digest` header does not match the body that arrived.
 */
final class DigestMismatchException extends SecurityException
{
    public function ucpErrorCode(): string
    {
        return 'digest_mismatch';
    }

    public function httpStatus(): int
    {
        return 400;
    }
}
