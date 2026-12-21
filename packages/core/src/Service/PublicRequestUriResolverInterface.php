<?php

declare(strict_types=1);

namespace Ucp\Sdk\Service;

use Ucp\Sdk\Domain\Http\HttpRequest;

/**
 * Works out the URI the caller actually used, behind proxies and load balancers.
 *
 * Signature verification covers `@target-uri`, so it must be the public URI and not the one the
 * application server happens to see.
 */
interface PublicRequestUriResolverInterface
{
    public function resolve(HttpRequest $request): string;
}
