<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Controller;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Error\ProtocolErrorCatalog;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\RestErrorRenderer;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Module\PermalinkModule;
use Ucp\Sdk\Protocol\ProtocolPackRegistry;
use Ucp\Sdk\Service\RuntimeConfigResolverInterface;
use Ucp\Sdk\Symfony\Bridge\SymfonyHttpBridge;

/**
 * Browser `GET` endpoint for `dev.ucp.shopping.permalink`, returning `303 See Other`.
 */
final class PermalinkController
{
    public function __construct(
        private readonly RuntimeConfigResolverInterface $configs,
        private readonly ProtocolPackRegistry $packs,
        private readonly RestErrorRenderer $restErrors,
        private readonly SymfonyHttpBridge $bridge,
        private readonly ?PermalinkModule $permalinks = null,
    ) {
    }

    public function redirect(Request $request, string $items = '', ?string $_ucp_version = null): Response
    {
        if ($this->permalinks === null) {
            return $this->notFound();
        }

        $http = $this->bridge->toSdkRequest($request, false);
        $config = $this->configs->resolve($http);
        $version = $_ucp_version !== null ? UcpProtocolVersion::tryFrom($_ucp_version) : $config->protocol->primaryVersion;
        if ($version === null || ! $config->protocol->serves($version)) {
            return $this->notFound();
        }

        $context = new RequestContext(Transport::Rest, $http, $config, bin2hex(random_bytes(8)), $version, $this->packs->get($version));

        $rawServerQuery = $request->server->get('QUERY_STRING');
        $rawQuery = is_string($rawServerQuery) ? $rawServerQuery : '';
        $target = $this->permalinks->redirect($items, $rawQuery, $context);

        return new Response('', Response::HTTP_SEE_OTHER, [
            'Location' => $target->location,
            'Cache-Control' => 'no-store',
        ]);
    }

    private function notFound(): Response
    {
        $error = ProtocolErrorCatalog::resolve(new UcpProtocolException(ProtocolErrorCode::EndpointNotFound));

        return SymfonyHttpBridge::toSymfonyResponse($this->restErrors->render($error));
    }
}
