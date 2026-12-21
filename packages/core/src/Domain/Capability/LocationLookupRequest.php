<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Capability;

use Ucp\Sdk\Domain\Common\Context;
use Ucp\Sdk\Domain\Common\Signals;

/**
 * `lookup_request` of `location_lookup.json`. The Business resolves and deduplicates `$ids`
 * before applying `distance`, `serves` and `filters`, which combine with AND.
 */
final class LocationLookupRequest
{
    /**
     * @param list<string>              $ids     canonical `Location.id` values, optionally aliases
     */
    public function __construct(
        public readonly array $ids,
        public readonly ?Context $context = null,
        public readonly ?Signals $signals = null,
        public readonly ?LocationDistance $distance = null,
        public readonly ?LocationServes $serves = null,
        public readonly ?LocationFilter $filters = null,
    ) {
        if ($ids === []) {
            throw new \InvalidArgumentException('A lookup needs at least one id.');
        }
    }
}
