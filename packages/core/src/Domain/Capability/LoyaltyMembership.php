<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Capability;

/**
 * A loyalty membership the Business accepted for one eligibility claim
 * (`loyalty.json#/$defs/loyalty_membership`).
 */
final class LoyaltyMembership
{
    /**
     * @param bool                    $provisional true when the membership still needs verification
     * @param string|null             $displayId   masked id for recognition; never set while provisional
     * @param list<MembershipTier>    $tiers
     * @param list<MembershipReward>  $rewards
     */
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly bool $provisional,
        public readonly ?string $displayId = null,
        public readonly array $tiers = [],
        public readonly array $rewards = [],
    ) {
        if (trim($id) === '' || trim($name) === '') {
            throw new \InvalidArgumentException('A loyalty membership needs an id and a name.');
        }

        if ($provisional && $displayId !== null) {
            throw new \InvalidArgumentException('A provisional membership must not expose a display id.');
        }
    }
}
