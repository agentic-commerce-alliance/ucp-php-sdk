<?php

declare(strict_types=1);

namespace Ucp\Example\Merchant\Bridge;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Ucp\Sdk\Symfony\Bridge\EmbeddedPageRendererInterface;

final readonly class DemoEmbeddedPageRenderer implements EmbeddedPageRendererInterface
{
    public function render(string $type, string $id, Request $request): ?Response
    {
        if (! in_array($type, ['cart', 'checkout', 'payment-action'], true)) {
            return null;
        }

        $safeType = htmlspecialchars($type, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8');
        $safeId = htmlspecialchars($id, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8');

        $html = <<<HTML
            <!DOCTYPE html>
            <html lang="en">
            <head>
              <meta charset="utf-8">
              <title>Alpine Gear Embedded {$safeType}</title>
            </head>
            <body data-ucp-type="{$safeType}" data-ucp-id="{$safeId}">
              <main>
                <h1>Alpine Gear Embedded {$safeType}</h1>
                <p>Resource: <code>{$safeId}</code></p>
              </main>
            </body>
            </html>
            HTML;

        return new Response($html, Response::HTTP_OK, ['Content-Type' => 'text/html; charset=utf-8']);
    }
}
