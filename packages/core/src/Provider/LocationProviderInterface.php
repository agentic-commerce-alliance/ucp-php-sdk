<?php

declare(strict_types=1);

namespace Ucp\Sdk\Provider;

use Ucp\Sdk\Domain\Capability\LocationLookupRequest;
use Ucp\Sdk\Domain\Capability\LocationLookupResult;
use Ucp\Sdk\Domain\Capability\LocationSearchRequest;
use Ucp\Sdk\Domain\Capability\LocationSearchResult;
use Ucp\Sdk\Kernel\RequestContext;

/**
 * The platform side of `dev.ucp.common.location.search` and `.lookup` (2026-08-25 and later).
 */
interface LocationProviderInterface
{
    public function search(LocationSearchRequest $request, RequestContext $context): LocationSearchResult;

    /**
     * Identifiers that do not resolve are simply absent from the result; the Business reports a
     * `batch_limit_applied` message when it processes only its maximum number of identifiers.
     */
    public function lookup(LocationLookupRequest $request, RequestContext $context): LocationLookupResult;
}
