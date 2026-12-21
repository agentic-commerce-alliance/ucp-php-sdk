<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Capability;

use Ucp\Sdk\Domain\Common\Message;

/**
 * `search_response` of `location_search.json`, without the `ucp` envelope.
 */
final class LocationSearchResult
{
    /**
     * @param list<Location> $locations
     * @param list<Message>  $messages
     */
    public function __construct(
        public readonly array $locations,
        public readonly ?LocationPage $pagination = null,
        public readonly array $messages = [],
    ) {
    }
}
