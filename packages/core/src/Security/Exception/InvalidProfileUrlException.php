<?php

declare(strict_types=1);

namespace Ucp\Sdk\Security\Exception;

/**
 * A profile or key URL is not a usable absolute URL at all.
 */
final class InvalidProfileUrlException extends SecurityException
{
    public function ucpErrorCode(): string
    {
        return 'invalid_profile_url';
    }

    public function httpStatus(): int
    {
        return 422;
    }
}
