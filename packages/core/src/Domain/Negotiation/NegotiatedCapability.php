<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Negotiation;

use Ucp\Sdk\Domain\Profile\ProfileEntity;

/**
 * A capability both parties support, at the highest version they share.
 */
final class NegotiatedCapability
{
    public function __construct(public readonly string $name, public readonly string $version, public readonly ProfileEntity $business)
    {
    }
}
