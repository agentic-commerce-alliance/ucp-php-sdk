<?php

declare(strict_types=1);

namespace Ucp\Sdk\Provider;

use Ucp\Sdk\Domain\Capability\LoyaltyEnrichmentRequest;
use Ucp\Sdk\Domain\Capability\LoyaltyMembership;
use Ucp\Sdk\Kernel\RequestContext;

/**
 * The platform side of `dev.ucp.common.loyalty`.
 */
interface LoyaltyProviderInterface
{
    /**
     * The memberships the Business accepts for the buyer's claims, keyed by the claim they
     * answer. A claim the Business does not recognise is left out, never an error.
     *
     * @return array<string, LoyaltyMembership>
     */
    public function memberships(LoyaltyEnrichmentRequest $request, RequestContext $context): array;
}
