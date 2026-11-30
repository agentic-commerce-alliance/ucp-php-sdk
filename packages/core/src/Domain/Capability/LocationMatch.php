<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Capability;

/**
 * One resolved location of a lookup together with the request identifiers that resolved to it
 * (`lookup_location.inputs`). Several identifiers resolving to one location share one match.
 */
final readonly class LocationMatch
{
    /**
     * @param list<string> $inputs identifiers exactly as supplied in the request
     */
    public function __construct(
        public Location $location,
        public array $inputs,
    ) {
        if ($inputs === []) {
            throw new \InvalidArgumentException('A lookup match must name the identifiers that resolved to it.');
        }
    }
}
