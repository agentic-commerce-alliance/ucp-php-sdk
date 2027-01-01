<?php

declare(strict_types=1);

namespace Ucp\Sdk\Service;

use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Error\UcpErrorCodeProviderInterface;

/**
 * Chooses the runtime configuration for one request, so a multi-tenant host can answer with a
 * different base URI, policy or transport set per shop.
 */
interface RuntimeConfigResolverInterface
{
    /**
     * @throws UcpErrorCodeProviderInterface to refuse the request, for example a
     *                                       `UcpProtocolException` with `ProtocolErrorCode::EndpointNotFound`
     *                                       for a shop that does not serve UCP. Every entry point renders it
     *                                       as that UCP error, the discovery profile included.
     */
    public function resolve(HttpRequest $request): RuntimeConfig;
}
