<?php

declare(strict_types=1);

namespace Ucp\Sdk\Repository\Record;

enum SigningKeyStatus: string
{
    case Active = 'active';
    /** Still published and still verifiable, but no longer used to sign. */
    case Retiring = 'retiring';
    /** No longer published; kept only until the retention window passes. */
    case Retired = 'retired';

    public function isPublished(): bool
    {
        return $this !== self::Retired;
    }
}
