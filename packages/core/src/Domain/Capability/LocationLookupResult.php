<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Capability;

/**
 * `lookup_response` of `location_lookup.json`, without the `ucp` envelope. May hold fewer
 * matches than requested identifiers, or more when one identifier resolves to several locations.
 */
final readonly class LocationLookupResult
{
    /**
     * @param list<LocationMatch>        $matches
     * @param list<array<string, mixed>> $messages e.g. `batch_limit_applied`
     */
    public function __construct(
        public array $matches,
        public array $messages = [],
    ) {
    }
}
