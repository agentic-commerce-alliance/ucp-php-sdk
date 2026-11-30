<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Catalog;

use Ucp\Sdk\Domain\Common\Attribution;
use Ucp\Sdk\Domain\Common\Context;
use Ucp\Sdk\Domain\Common\Signals;

/**
 * `search_catalog`: free text plus the optional hints every catalog request may carry.
 */
final readonly class CatalogSearchQuery
{
    public function __construct(
        public ?string $query = null,
        public ?SearchFilters $filters = null,
        public ?PaginationRequest $pagination = null,
        public ?Context $context = null,
        public ?Signals $signals = null,
        public ?Attribution $attribution = null,
    ) {
    }
}
