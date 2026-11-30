<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Capability;

/**
 * `search_response` of `location_search.json`, without the `ucp` envelope.
 */
final readonly class LocationSearchResult
{
    /**
     * @param list<Location>             $locations
     * @param list<array<string, mixed>> $messages  `types/message.json` entries
     */
    public function __construct(
        public array $locations,
        public ?LocationPage $pagination = null,
        public array $messages = [],
    ) {
    }
}
