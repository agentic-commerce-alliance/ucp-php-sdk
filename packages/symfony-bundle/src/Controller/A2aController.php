<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Controller;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Ucp\Sdk\Domain\Http\TransportRequest;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Error\RestErrorRenderer;
use Ucp\Sdk\Internal\Json;
use Ucp\Sdk\Kernel\UcpKernel;
use Ucp\Sdk\Service\RuntimeConfigResolverInterface;
use Ucp\Sdk\Symfony\Bridge\A2aAgentCardBuilder;
use Ucp\Sdk\Symfony\Bridge\SymfonyHttpBridge;

/**
 * Spec-compliant A2A surface (#239, #254):
 * - `GET /.well-known/agent-card.json` (and `/ucp/{version}/agent-card.json`) declaring the UCP
 *   extension URI in `capabilities.extensions` and pointing `url` at `/ucp[/<version>]/a2a`.
 * - `POST /ucp[/<version>]/a2a` delegating `message/send` JSON-RPC 2.0 requests through {@see UcpKernel}
 *   so every refusal (auth, profile, body size, JSON parse, operation error) renders via
 *   {@see \Ucp\Sdk\Error\JsonRpcErrorRenderer}.
 */
final class A2aController
{
    public function __construct(
        private readonly UcpKernel $kernel,
        private readonly RuntimeConfigResolverInterface $configs,
        private readonly A2aAgentCardBuilder $cardBuilder,
        private readonly RestErrorRenderer $restErrors,
        private readonly SymfonyHttpBridge $bridge,
    ) {
    }

    public function agentCard(Request $request, ?string $_ucp_version = null): Response
    {
        $resolved = ResolvedRequest::resolve($request, $_ucp_version, Transport::A2a, $this->bridge, $this->configs);

        if (! $resolved instanceof ResolvedRequest) {
            return ResolvedRequest::error($this->restErrors, $resolved);
        }

        [$config, $version] = [$resolved->config, $resolved->version];

        return new Response(
            Json::encode($this->cardBuilder->build($config, $version)),
            Response::HTTP_OK,
            [
                'Content-Type' => 'application/json',
                'Cache-Control' => 'public, max-age=300',
            ],
        );
    }

    public function rpc(Request $request, ?string $_ucp_version = null): Response
    {
        $http = $this->bridge->toSdkRequest($request);
        $routeVersion = $_ucp_version !== null ? UcpProtocolVersion::tryFrom($_ucp_version) : null;
        $result = $this->kernel->handle(new TransportRequest(Transport::A2a, $http, $routeVersion));

        return SymfonyHttpBridge::toSymfonyResponse($result->response);
    }
}
