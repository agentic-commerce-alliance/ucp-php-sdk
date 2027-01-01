<?php

declare(strict_types=1);

namespace Ucp\Sdk\Provider;

use Ucp\Sdk\Domain\Catalog\CatalogLookupQuery;
use Ucp\Sdk\Domain\Catalog\CatalogLookupResult;
use Ucp\Sdk\Domain\Catalog\CatalogSearchQuery;
use Ucp\Sdk\Domain\Catalog\CatalogSearchResult;
use Ucp\Sdk\Domain\Catalog\ProductDetail;
use Ucp\Sdk\Domain\Catalog\ProductQuery;
use Ucp\Sdk\Kernel\RequestContext;

/**
 * What a platform integration implements to serve the catalog capabilities. Wire-free: it takes
 * and returns canonical models, so the same provider answers both protocol versions.
 */
interface CatalogProviderInterface
{
    public function search(CatalogSearchQuery $query, RequestContext $context): CatalogSearchResult;

    public function lookup(CatalogLookupQuery $query, RequestContext $context): CatalogLookupResult;

    /**
     * @throws \Ucp\Sdk\Error\ResourceNotFoundException when no product has the id
     */
    public function product(ProductQuery $query, RequestContext $context): ProductDetail;
}
