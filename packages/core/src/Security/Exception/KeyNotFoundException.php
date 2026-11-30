<?php

declare(strict_types=1);

namespace Ucp\Sdk\Security\Exception;

/**
 * The key a signature names is not in any key set the caller supplied.
 */
final class KeyNotFoundException extends SecurityException
{
    public function ucpErrorCode(): string
    {
        return 'key_not_found';
    }

    public function httpStatus(): int
    {
        return 401;
    }
}
