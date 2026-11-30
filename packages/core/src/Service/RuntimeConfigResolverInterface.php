<?php

declare(strict_types=1);

namespace Ucp\Sdk\Service;

use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Domain\Http\HttpRequest;

/**
 * Chooses the runtime configuration for one request, so a multi-tenant host can answer with a
 * different base URI, policy or transport set per shop.
 */
interface RuntimeConfigResolverInterface
{
    public function resolve(HttpRequest $request): RuntimeConfig;
}
