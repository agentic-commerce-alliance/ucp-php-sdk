<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Controller;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Ucp\Sdk\Domain\Http\TransportRequest;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Kernel\UcpKernel;
use Ucp\Sdk\Symfony\Bridge\SymfonyHttpBridge;

/**
 * Single REST front controller delegating 100% of `/ucp[/<version>]/v1/*` requests to {@see UcpKernel}
 * through the bundle's {@see \Ucp\Sdk\Service\PublicRequestUriResolverInterface} (#213, #242).
 */
final readonly class RestFrontController
{
    public function __construct(private UcpKernel $kernel)
    {
    }

    public function handle(Request $request, ?string $_ucp_version = null): Response
    {
        $http = SymfonyHttpBridge::toSdkRequest($request);
        $routeVersion = $_ucp_version !== null ? UcpProtocolVersion::tryFrom($_ucp_version) : null;
        $result = $this->kernel->handle(new TransportRequest(Transport::Rest, $http, $routeVersion));

        return SymfonyHttpBridge::toSymfonyResponse($result->response);
    }
}
