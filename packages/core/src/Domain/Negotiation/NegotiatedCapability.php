<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Negotiation;

use Ucp\Sdk\Domain\Profile\ProfileEntity;

/**
 * A capability both parties support, at the highest version they share.
 */
final readonly class NegotiatedCapability
{
    public function __construct(public string $name, public string $version, public ProfileEntity $business)
    {
    }
}
