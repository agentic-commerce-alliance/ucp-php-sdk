<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Capability;

use Ucp\Sdk\Domain\Common\Message;

/**
 * `lookup_response` of `location_lookup.json`, without the `ucp` envelope. May hold fewer
 * matches than requested identifiers, or more when one identifier resolves to several locations.
 */
final class LocationLookupResult
{
    /**
     * @param list<LocationMatch> $matches
     * @param list<Message>       $messages e.g. `batch_limit_applied`
     */
    public function __construct(
        public readonly array $matches,
        public readonly array $messages = [],
    ) {
    }
}
