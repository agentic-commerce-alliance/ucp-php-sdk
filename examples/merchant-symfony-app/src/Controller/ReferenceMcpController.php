<?php

declare(strict_types=1);

namespace Ucp\Example\Merchant\Controller;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Ucp\Sdk\Domain\Http\TransportRequest;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Error\JsonRpcErrorRenderer;
use Ucp\Sdk\Error\ProtocolErrorCatalog;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Kernel\Operation\McpTransportBinding;
use Ucp\Sdk\Kernel\Operation\OperationRegistry;
use Ucp\Sdk\Kernel\Operation\ToolDescriptorGenerator;
use Ucp\Sdk\Kernel\UcpKernel;
use Ucp\Sdk\Service\RuntimeConfigResolverInterface;
use Ucp\Sdk\Symfony\Bridge\SymfonyHttpBridge;

/**
 * Reference Streamable-HTTP MCP endpoint (`POST /ucp[/<version>]/mcp`) showing how an adopter
 * splits MCP between its own server and the SDK.
 *
 * The MCP session methods, `initialize` and `tools/list`, belong to the host's MCP server; this
 * controller stands in for one. Every `tools/call` is a UCP operation and goes through
 * {@see UcpKernel} on {@see Transport::Mcp}, so it gets the same signature verification, agent
 * profile, negotiation, idempotency and error rendering as REST and A2A, and its arguments follow
 * the UCP MCP binding (`meta`, `id`, and the body under the resource name).
 */
final readonly class ReferenceMcpController
{
    public function __construct(
        private UcpKernel $kernel,
        private RuntimeConfigResolverInterface $configs,
        private OperationRegistry $operations,
        private ToolDescriptorGenerator $tools,
        private JsonRpcErrorRenderer $jsonRpcErrors,
    ) {
    }

    public function handle(Request $request, ?string $_ucp_version = null): Response
    {
        $http = SymfonyHttpBridge::toSdkRequest($request);
        $routeVersion = $_ucp_version !== null ? UcpProtocolVersion::tryFrom($_ucp_version) : null;
        $decoded = json_decode($http->body, true);
        $method = is_array($decoded) ? ($decoded['method'] ?? null) : null;

        if ($method === McpTransportBinding::METHOD) {
            return SymfonyHttpBridge::toSymfonyResponse($this->kernel->handle(new TransportRequest(Transport::Mcp, $http, $routeVersion))->response);
        }

        $rpcId = is_array($decoded) && (is_string($decoded['id'] ?? null) || is_int($decoded['id'] ?? null)) ? $decoded['id'] : null;

        try {
            $config = $this->configs->resolve($http);
            $version = $_ucp_version !== null ? $routeVersion : $config->protocol->primaryVersion;

            if (! $config->transport->isEnabled(Transport::Mcp) || $version === null || ! $config->protocol->serves($version)) {
                throw new UcpProtocolException(ProtocolErrorCode::EndpointNotFound);
            }

            if (! is_array($decoded) || ($decoded['jsonrpc'] ?? null) !== '2.0' || ! is_string($method)) {
                throw new UcpProtocolException(ProtocolErrorCode::InvalidRequest, 'Expected a JSON-RPC 2.0 MCP request.');
            }

            $result = match ($method) {
                'initialize' => [
                    'protocolVersion' => '2025-03-26',
                    'capabilities' => ['tools' => ['listChanged' => false]],
                    'serverInfo' => ['name' => 'ucp-php-sdk-reference-merchant', 'version' => $version->value],
                ],
                'tools/list' => [
                    'tools' => array_map(
                        static fn ($tool): array => ['name' => $tool->name, 'description' => $tool->description, 'inputSchema' => $tool->inputSchema],
                        $this->tools->generate($this->operations, $config->protocol->enabledCapabilities !== [] ? $config->protocol->enabledCapabilities : null, $version),
                    ),
                ],
                default => throw new UcpProtocolException(ProtocolErrorCode::InvalidRequest, sprintf('Unknown MCP method "%s".', $method)),
            };

            return new Response(
                json_encode(['jsonrpc' => '2.0', 'id' => $rpcId, 'result' => $result], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES),
                Response::HTTP_OK,
                ['Content-Type' => 'application/json'],
            );
        } catch (\Throwable $e) {
            return SymfonyHttpBridge::toSymfonyResponse($this->jsonRpcErrors->render(ProtocolErrorCatalog::resolve($e), $rpcId));
        }
    }
}
