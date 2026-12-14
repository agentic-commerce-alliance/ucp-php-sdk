<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Capability;

/**
 * One resolved location of a lookup together with the request identifiers that resolved to it
 * (`lookup_location.inputs`). Several identifiers resolving to one location share one match.
 */
final class LocationMatch
{
    /**
     * @param list<string> $inputs identifiers exactly as supplied in the request
     */
    public function __construct(
        public readonly Location $location,
        public readonly array $inputs,
    ) {
        if ($inputs === []) {
            throw new \InvalidArgumentException('A lookup match must name the identifiers that resolved to it.');
        }
    }
}
