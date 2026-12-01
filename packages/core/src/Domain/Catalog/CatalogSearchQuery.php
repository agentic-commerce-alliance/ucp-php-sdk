<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Catalog;

use Ucp\Sdk\Domain\Common\Attribution;
use Ucp\Sdk\Domain\Common\Context;
use Ucp\Sdk\Domain\Common\Signals;

/**
 * `search_catalog`: free text plus the optional hints every catalog request may carry.
 */
final class CatalogSearchQuery
{
    public function __construct(
        public readonly ?string $query = null,
        public readonly ?SearchFilters $filters = null,
        public readonly ?PaginationRequest $pagination = null,
        public readonly ?Context $context = null,
        public readonly ?Signals $signals = null,
        public readonly ?Attribution $attribution = null,
    ) {
    }
}
