<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol\Version\Shared;

use Ucp\Sdk\Domain\Capability\EarningBreakdown;
use Ucp\Sdk\Domain\Capability\LoyaltyMembership;
use Ucp\Sdk\Domain\Capability\MembershipReward;
use Ucp\Sdk\Domain\Capability\MembershipTier;
use Ucp\Sdk\Domain\Capability\MembershipTierBenefit;
use Ucp\Sdk\Domain\Common\JsonObject;
use Ucp\Sdk\Enum\UcpProtocolVersion;

/**
 * Wire shape of `dev.ucp.common.loyalty`, an extension that adds a top-level `loyalty` map to
 * catalog search and lookup responses, carts and checkouts, and reads the buyer's claims from
 * `context.eligibility`. The loyalty schema is identical in 2026-04-08 and 2026-08-25 apart from
 * one `$ref` path, so the behaviour lives here and each version's codec only names itself.
 */
abstract class AbstractLoyaltyCodec
{
    private const CLAIM_PATTERN = '/^[a-z](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9_-]*[a-z0-9_])?)+$/';

    abstract public function version(): UcpProtocolVersion;

    /**
     * The reverse-domain claims the buyer asserted. Values that are not reverse-domain names are
     * dropped without error, as the spec requires for unrecognised claims.
     *
     * @param array<array-key, mixed> $requestPayload
     *
     * @return list<string>
     */
    public function eligibilityClaims(array $requestPayload): array
    {
        $context = $requestPayload['context'] ?? null;
        $claims = is_array($context) ? ($context['eligibility'] ?? null) : null;
        if (! is_array($claims)) {
            return [];
        }

        $valid = [];
        foreach ($claims as $claim) {
            if (is_string($claim) && preg_match(self::CLAIM_PATTERN, $claim) === 1) {
                $valid[$claim] = $claim;
            }
        }

        return array_values($valid);
    }

    /**
     * Adds the `loyalty` map to an encoded response body. A body without memberships is returned
     * unchanged: the schema has no empty form of the extension.
     *
     * @param array<array-key, mixed>        $body
     * @param array<string, LoyaltyMembership> $memberships keyed by eligibility claim
     *
     * @return array<array-key, mixed>
     */
    public function attach(array $body, array $memberships): array
    {
        if ($memberships === []) {
            return $body;
        }

        $map = [];
        foreach ($memberships as $claim => $membership) {
            if (preg_match(self::CLAIM_PATTERN, $claim) !== 1) {
                throw new \InvalidArgumentException(sprintf('"%s" is not a reverse-domain eligibility claim.', $claim));
            }

            $map[$claim] = $this->membership($membership);
        }

        $body['loyalty'] = new JsonObject($map);

        return $body;
    }

    /**
     * @return array<string, mixed>
     */
    private function membership(LoyaltyMembership $membership): array
    {
        $wire = ['id' => $membership->id, 'name' => $membership->name, 'provisional' => $membership->provisional];
        if ($membership->displayId !== null) {
            $wire['display_id'] = $membership->displayId;
        }

        if ($membership->tiers !== []) {
            $wire['tiers'] = array_map($this->tier(...), $membership->tiers);
        }

        if ($membership->rewards !== []) {
            $wire['rewards'] = array_map($this->reward(...), $membership->rewards);
        }

        return $wire;
    }

    /**
     * @return array<string, mixed>
     */
    private function tier(MembershipTier $tier): array
    {
        $wire = ['id' => $tier->id, 'name' => $tier->name];
        if ($tier->benefits !== []) {
            $wire['benefits'] = array_map(
                static fn (MembershipTierBenefit $benefit): array => ['id' => $benefit->id, 'description' => $benefit->description],
                $tier->benefits,
            );
        }

        return $wire;
    }

    /**
     * @return array<string, mixed>
     */
    private function reward(MembershipReward $reward): array
    {
        $wire = ['currency' => [
            'name' => $reward->currency->name,
            'code' => $reward->currency->code,
            'decimal_places' => $reward->currency->decimalPlaces,
        ]];

        if ($reward->earningForecast !== null) {
            $forecast = ['amount' => $reward->earningForecast->amount];
            if ($reward->earningForecast->breakdown !== []) {
                $forecast['breakdown'] = array_map($this->breakdown(...), $reward->earningForecast->breakdown);
            }

            $wire['earning_forecast'] = $forecast;
        }

        return $wire;
    }

    /**
     * @return array<string, mixed>
     */
    private function breakdown(EarningBreakdown $breakdown): array
    {
        $wire = ['id' => $breakdown->id, 'amount' => $breakdown->amount, 'description' => $breakdown->description];
        if ($breakdown->benefitId !== null) {
            $wire['benefit_id'] = $breakdown->benefitId;
        }

        return $wire;
    }
}
