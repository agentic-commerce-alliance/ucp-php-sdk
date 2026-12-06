<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Bridge;

use Symfony\Component\HttpFoundation\Response;

/**
 * Optional host-application hook to render custom HTML/JS for embedded UCP pages
 * (`cart`, `checkout`, `payment-action`).
 *
 * Renderers are asked in turn; the first that returns a response wins, and `null` passes the page
 * on. `EmbeddedController` adds the frame-ancestors, CORS and privacy headers to whatever is
 * returned, and renders an exception a renderer throws as an error response with the same headers
 * (`not_found` as `404`).
 */
interface EmbeddedPageRendererInterface
{
    public function render(EmbeddedPage $page): ?Response;
}
