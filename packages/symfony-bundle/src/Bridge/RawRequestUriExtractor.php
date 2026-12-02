<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Bridge;

use Symfony\Component\HttpFoundation\Request;

/**
 * Default {@see RequestUriExtractorInterface}: the `REQUEST_URI` server parameter as the
 * application server received it, see {@see SymfonyPublicRequestUriResolver::rawRequestUri()}.
 */
final class RawRequestUriExtractor implements RequestUriExtractorInterface
{
    public function extract(Request $request): string
    {
        return SymfonyPublicRequestUriResolver::rawRequestUri($request);
    }
}
