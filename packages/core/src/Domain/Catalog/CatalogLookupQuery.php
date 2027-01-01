<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Catalog;

use Ucp\Sdk\Domain\Common\Attribution;
use Ucp\Sdk\Domain\Common\Context;
use Ucp\Sdk\Domain\Common\Signals;

/**
 * `lookup_catalog`: fetch products or variants by identifier. An id may name a product or a
 * variant; each returned variant says which id it answers (`InputCorrelation`).
 */
final class CatalogLookupQuery
{
    /**
     * @param list<string> $ids
     */
    public function __construct(
        public readonly array $ids,
        public readonly ?SearchFilters $filters = null,
        public readonly ?Context $context = null,
        public readonly ?Signals $signals = null,
        public readonly ?Attribution $attribution = null,
    ) {
        if ($ids === []) {
            throw new \InvalidArgumentException('A lookup needs at least one id.');
        }
    }
}
