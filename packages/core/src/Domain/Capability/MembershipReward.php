<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Capability;

/**
 * One reward type of a membership with its optional earning forecast.
 */
final readonly class MembershipReward
{
    public function __construct(
        public RewardCurrency $currency,
        public ?EarningForecast $earningForecast = null,
    ) {
    }
}
