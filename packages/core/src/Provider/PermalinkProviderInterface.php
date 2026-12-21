<?php

declare(strict_types=1);

namespace Ucp\Sdk\Provider;

use Ucp\Sdk\Domain\Capability\PermalinkIntent;
use Ucp\Sdk\Domain\Capability\PermalinkRedirect;
use Ucp\Sdk\Kernel\RequestContext;

/**
 * The platform side of `dev.ucp.shopping.permalink`: the Business's browser endpoint and what a
 * permalink resolves to. Platforms apply the intent through their public cart and checkout
 * boundaries, then pick the buyer-facing destination (possibly cross-origin).
 */
interface PermalinkProviderInterface
{
    /**
     * The absolute HTTPS endpoint advertised as `config.endpoint`: no query, fragment, userinfo
     * or trailing slash.
     */
    public function endpoint(RequestContext $context): string;

    public function resolve(PermalinkIntent $intent, RequestContext $context): PermalinkRedirect;

    /**
     * Where a malformed permalink is sent instead of an error page.
     */
    public function fallback(RequestContext $context): PermalinkRedirect;
}
