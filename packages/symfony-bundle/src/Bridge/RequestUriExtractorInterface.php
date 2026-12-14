<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Bridge;

use Symfony\Component\HttpFoundation\Request;

/**
 * Turns a Symfony {@see Request} into the absolute URI the SDK's `HttpRequest` starts from.
 *
 * Replace it when the host platform rewrites the request before the bundle's controllers run. A
 * platform that strips a path prefix such as a sales-channel `/de` from `REQUEST_URI` keeps the
 * original somewhere; returning the URI with that prefix here means both
 * `RuntimeConfigResolverInterface` and `PublicRequestUriResolverInterface` see it from the start,
 * so neither has to restore it.
 *
 * Take scheme, host and port from the request's trusted-proxy-aware getters, never from forwarded
 * headers directly: signature verification covers `@target-uri`, so a client must not be able to
 * choose the URI its signature is checked against.
 */
interface RequestUriExtractorInterface
{
    public function extract(Request $request): string;
}
