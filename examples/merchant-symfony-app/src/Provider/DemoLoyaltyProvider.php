<?php

declare(strict_types=1);

namespace Ucp\Example\Merchant\Provider;

use Ucp\Sdk\Domain\Capability\EarningForecast;
use Ucp\Sdk\Domain\Capability\LoyaltyEnrichmentRequest;
use Ucp\Sdk\Domain\Capability\LoyaltyMembership;
use Ucp\Sdk\Domain\Capability\MembershipReward;
use Ucp\Sdk\Domain\Capability\MembershipTier;
use Ucp\Sdk\Domain\Capability\MembershipTierBenefit;
use Ucp\Sdk\Domain\Capability\RewardCurrency;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Provider\LoyaltyProviderInterface;

final readonly class DemoLoyaltyProvider implements LoyaltyProviderInterface
{
    public function memberships(LoyaltyEnrichmentRequest $request, RequestContext $context): array
    {
        $result = [];

        foreach ($request->claims as $claim) {
            $result[$claim] = new LoyaltyMembership(
                'prog_alpine_rewards',
                'Alpine Rewards',
                false,
                'ALP-****-4242',
                [
                    new MembershipTier('gold', 'Gold Explorer', [
                        new MembershipTierBenefit('free_shipping', 'Free standard shipping on all orders'),
                    ]),
                ],
                [
                    new MembershipReward(
                        new RewardCurrency('Alpine Points', 'POINTS'),
                        new EarningForecast(150),
                    ),
                ],
            );
        }

        return $result;
    }
}
