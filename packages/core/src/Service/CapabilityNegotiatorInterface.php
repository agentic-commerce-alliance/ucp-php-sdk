<?php

declare(strict_types=1);

namespace Ucp\Sdk\Service;

use Ucp\Sdk\Domain\Negotiation\NegotiationResult;
use Ucp\Sdk\Domain\Negotiation\VersionRequirements;
use Ucp\Sdk\Domain\Profile\BusinessProfile;
use Ucp\Sdk\Domain\Profile\PlatformProfile;

/**
 * Intersects the platform's profile with this business's profile.
 */
interface CapabilityNegotiatorInterface
{
    /**
     * @param array<string, VersionRequirements> $requirements the `requires` object of each extension, by capability name,
     *                                                         as declared in that extension's schema (not in the profile)
     */
    public function negotiate(BusinessProfile $business, PlatformProfile $platform, array $requirements = []): NegotiationResult;
}
