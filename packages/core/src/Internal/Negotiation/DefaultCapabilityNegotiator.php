<?php

declare(strict_types=1);

namespace Ucp\Sdk\Internal\Negotiation;

use Ucp\Sdk\Domain\Negotiation\NegotiatedCapability;
use Ucp\Sdk\Domain\Negotiation\NegotiationResult;
use Ucp\Sdk\Domain\Negotiation\VersionRequirements;
use Ucp\Sdk\Domain\Profile\BusinessProfile;
use Ucp\Sdk\Domain\Profile\PlatformProfile;
use Ucp\Sdk\Domain\Profile\ProfileEntity;
use Ucp\Sdk\Service\CapabilityNegotiatorInterface;

/**
 * Capability negotiation as the spec defines it (overview, "Capability Negotiation"):
 *
 * 1. a capability is in the intersection when both profiles list it at the same version; with
 *    several shared versions the latest date wins, with none the capability is excluded;
 * 2. an extension whose parents (`extends`) are all gone is pruned, repeatedly, until stable;
 * 3. `requires` does not select versions, it verifies the selected ones: an extension whose
 *    requirements fail is excluded and the pruning runs again.
 */
final readonly class DefaultCapabilityNegotiator implements CapabilityNegotiatorInterface
{
    public function negotiate(BusinessProfile $business, PlatformProfile $platform, array $requirements = []): NegotiationResult
    {
        $selected = $this->intersect($business->capabilities, $platform->capabilities);

        do {
            $before = count($selected);
            $selected = $this->pruneOrphans($selected);
            $selected = $this->dropUnmet($selected, $requirements, $business->version);
        } while (count($selected) !== $before);

        return new NegotiationResult(
            $business->version,
            $selected,
            $this->intersectPaymentHandlers($business->paymentHandlers, $platform->paymentHandlers),
        );
    }

    /**
     * @param array<string, list<ProfileEntity>> $business
     * @param array<string, list<ProfileEntity>> $platform
     *
     * @return array<string, NegotiatedCapability>
     */
    private function intersect(array $business, array $platform): array
    {
        $selected = [];

        foreach ($business as $name => $entries) {
            $versions = $this->versions($platform[$name] ?? []);
            $shared = array_filter($entries, static fn (ProfileEntity $entry): bool => in_array($entry->version, $versions, true));

            if ($shared === []) {
                continue;
            }

            usort($shared, static fn (ProfileEntity $a, ProfileEntity $b): int => strcmp($b->version, $a->version));
            $selected[$name] = new NegotiatedCapability($name, $shared[0]->version, $shared[0]);
        }

        return $selected;
    }

    /**
     * @param array<string, NegotiatedCapability> $selected
     *
     * @return array<string, NegotiatedCapability>
     */
    private function pruneOrphans(array $selected): array
    {
        do {
            $before = count($selected);

            foreach ($selected as $name => $capability) {
                $parents = $capability->business->extends;

                if ($parents !== [] && array_intersect($parents, array_keys($selected)) === []) {
                    unset($selected[$name]);
                }
            }
        } while (count($selected) !== $before);

        return $selected;
    }

    /**
     * @param array<string, NegotiatedCapability> $selected
     * @param array<string, VersionRequirements>  $requirements
     *
     * @return array<string, NegotiatedCapability>
     */
    private function dropUnmet(array $selected, array $requirements, string $protocolVersion): array
    {
        foreach ($selected as $name => $capability) {
            $required = $requirements[$name] ?? null;

            if ($required !== null && ! $this->satisfied($required, $selected, $protocolVersion)) {
                unset($selected[$name]);
            }
        }

        return $selected;
    }

    /**
     * @param array<string, NegotiatedCapability> $selected
     */
    private function satisfied(VersionRequirements $required, array $selected, string $protocolVersion): bool
    {
        if ($required->protocol !== null && ! $required->protocol->accepts($protocolVersion)) {
            return false;
        }

        foreach ($required->capabilities as $name => $constraint) {
            if (! isset($selected[$name]) || ! $constraint->accepts($selected[$name]->version)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Payment handlers carry no spec-defined intersection beyond their registry name, so the
     * SDK keeps the business's own entries (their ids are the business's to choose) for each
     * handler name the platform also lists at one of the same versions.
     *
     * @param array<string, list<ProfileEntity>> $business
     * @param array<string, list<ProfileEntity>> $platform
     *
     * @return array<string, list<ProfileEntity>>
     */
    private function intersectPaymentHandlers(array $business, array $platform): array
    {
        $shared = [];

        foreach ($business as $name => $entries) {
            $versions = $this->versions($platform[$name] ?? []);
            $usable = array_values(array_filter($entries, static fn (ProfileEntity $entry): bool => in_array($entry->version, $versions, true)));

            if ($usable !== []) {
                $shared[$name] = $usable;
            }
        }

        return $shared;
    }

    /**
     * @param list<ProfileEntity> $entries
     *
     * @return list<string>
     */
    private function versions(array $entries): array
    {
        return array_map(static fn (ProfileEntity $entry): string => $entry->version, $entries);
    }
}
