<?php

declare(strict_types=1);

namespace Ucp\Sdk\Security\Exception;

/**
 * A profile or key URL points somewhere the SSRF policy refuses to fetch from.
 */
final class UnsafeUrlException extends SecurityException
{
    public function ucpErrorCode(): string
    {
        return 'profile_not_trusted';
    }

    public function httpStatus(): int
    {
        return 403;
    }
}
