<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Controller;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Error\ProtocolErrorCatalog;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\RestErrorRenderer;
use Ucp\Sdk\Error\UcpErrorCodeProviderInterface;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Service\RuntimeConfigResolverInterface;
use Ucp\Sdk\Symfony\Bridge\SymfonyHttpBridge;

/**
 * A request, the runtime configuration resolved for it and the protocol version it addresses, for
 * the controllers that answer outside the kernel. A resolver that refuses the request throws a
 * {@see UcpErrorCodeProviderInterface}; it is answered with that UCP error, as the kernel does. A
 * version or transport the configuration does not serve is answered with `endpoint_not_found`.
 *
 * @internal
 */
final class ResolvedRequest
{
    /**
     * @param UcpProtocolVersion $version the version the route addresses, or the primary one when it has no version segment
     */
    private function __construct(
        public readonly HttpRequest $http,
        public readonly RuntimeConfig $config,
        public readonly UcpProtocolVersion $version,
    ) {
    }

    /**
     * @param Transport|null $transport a transport the endpoint belongs to, which the configuration must enable
     *
     * @return self|\Throwable the resolved request, or the refusal for the caller to render with {@see self::error()}
     */
    public static function resolve(Request $request, ?string $routeVersion, ?Transport $transport, SymfonyHttpBridge $bridge, RuntimeConfigResolverInterface $configs): self|\Throwable
    {
        $http = $bridge->toSdkRequest($request, false);

        try {
            $config = $configs->resolve($http);
        } catch (UcpErrorCodeProviderInterface $refusal) {
            return $refusal;
        }

        $version = $routeVersion !== null ? UcpProtocolVersion::tryFrom($routeVersion) : $config->protocol->primaryVersion;

        if ($version === null || ! $config->protocol->serves($version) || ($transport !== null && ! $config->transport->isEnabled($transport))) {
            return new UcpProtocolException(ProtocolErrorCode::EndpointNotFound);
        }

        return new self($http, $config, $version);
    }

    public static function error(RestErrorRenderer $errors, \Throwable $failure): Response
    {
        return SymfonyHttpBridge::toSymfonyResponse($errors->render(ProtocolErrorCatalog::resolve($failure)));
    }
}
