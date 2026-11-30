<?php

declare(strict_types=1);

namespace Ucp\Example\Merchant\Controller;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Error\JsonRpcErrorRenderer;
use Ucp\Sdk\Error\ProtocolErrorCatalog;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Internal\Json;
use Ucp\Sdk\Kernel\Operation\OperationCall;
use Ucp\Sdk\Kernel\Operation\OperationRegistry;
use Ucp\Sdk\Kernel\Operation\ToolDescriptorGenerator;
use Ucp\Sdk\Kernel\Operation\UcpOperationBus;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Protocol\ProtocolPackRegistry;
use Ucp\Sdk\Service\RuntimeConfigResolverInterface;
use Ucp\Sdk\Symfony\Bridge\SymfonyHttpBridge;

/**
 * Thin (~75-line) reference Streamable-HTTP MCP controller (`POST /ucp[/<version>]/mcp`) showing
 * how any Symfony adopter wires MCP onto `UcpOperationBus` + `ToolDescriptorGenerator` +
 * `JsonRpcErrorRenderer` without duplicating capability logic.
 */
final readonly class ReferenceMcpController
{
    public function __construct(
        private RuntimeConfigResolverInterface $configs,
        private ProtocolPackRegistry $packs,
        private OperationRegistry $operations,
        private ToolDescriptorGenerator $tools,
        private UcpOperationBus $bus,
        private JsonRpcErrorRenderer $jsonRpcErrors,
    ) {
    }

    public function handle(Request $request, ?string $_ucp_version = null): Response
    {
        $http = SymfonyHttpBridge::toSdkRequest($request);
        $config = $this->configs->resolve($http);
        $version = $_ucp_version !== null ? UcpProtocolVersion::tryFrom($_ucp_version) : $config->protocol->primaryVersion;
        $decoded = json_decode($http->body, true);
        $rpcId = is_array($decoded) && (is_string($decoded['id'] ?? null) || is_int($decoded['id'] ?? null)) ? $decoded['id'] : null;

        try {
            if (! $config->transport->isEnabled(Transport::Mcp) || $version === null || ! $config->protocol->serves($version)) {
                throw new UcpProtocolException(ProtocolErrorCode::EndpointNotFound);
            }

            if (! is_array($decoded) || ($decoded['jsonrpc'] ?? null) !== '2.0' || ! is_string($decoded['method'] ?? null)) {
                throw new UcpProtocolException(ProtocolErrorCode::InvalidRequest, 'Expected a JSON-RPC 2.0 MCP request.');
            }

            $params = is_array($decoded['params'] ?? null) ? $decoded['params'] : [];
            $result = match ($decoded['method']) {
                'initialize' => [
                    'protocolVersion' => '2025-03-26',
                    'capabilities' => ['tools' => ['listChanged' => false]],
                    'serverInfo' => ['name' => 'ucp-php-sdk-reference-merchant', 'version' => $version->value],
                ],
                'tools/list' => [
                    'tools' => array_map(
                        static fn ($tool): array => ['name' => $tool->name, 'description' => $tool->description, 'inputSchema' => $tool->inputSchema],
                        $this->tools->generate($this->operations),
                    ),
                ],
                'tools/call' => $this->callTool($params, $http, $config, $version),
                default => throw new UcpProtocolException(ProtocolErrorCode::InvalidRequest, sprintf('Unknown MCP method "%s".', $decoded['method'])),
            };

            return new Response(Json::encode(['jsonrpc' => '2.0', 'id' => $rpcId, 'result' => $result]), Response::HTTP_OK, ['Content-Type' => 'application/json']);
        } catch (\Throwable $e) {
            return SymfonyHttpBridge::toSymfonyResponse($this->jsonRpcErrors->render(ProtocolErrorCatalog::resolve($e), $rpcId));
        }
    }

    /**
     * @param array<array-key, mixed> $params
     *
     * @return array<string, mixed>
     */
    private function callTool(array $params, \Ucp\Sdk\Domain\Http\HttpRequest $http, \Ucp\Sdk\Config\RuntimeConfig $config, UcpProtocolVersion $version): array
    {
        $toolName = is_string($params['name'] ?? null) ? $params['name'] : '';
        $arguments = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];
        $definition = $this->operations->byToolName($toolName);

        if ($definition === null) {
            throw new UcpProtocolException(ProtocolErrorCode::EndpointNotFound, sprintf('Unknown MCP tool "%s".', $toolName));
        }

        $resourceId = is_string($arguments['id'] ?? null) ? $arguments['id'] : null;
        /** @var array<string, mixed> $payload */
        $payload = is_array($arguments['payload'] ?? null) ? $arguments['payload'] : [];
        $context = new RequestContext(Transport::Mcp, $http, $config, bin2hex(random_bytes(8)), $version, $this->packs->get($version));
        $outcome = $this->bus->execute(new OperationCall($definition->name, $payload, $resourceId), $context);

        return [
            'structuredContent' => $outcome->body,
            'content' => [['type' => 'text', 'text' => Json::encode($outcome->body)]],
            'isError' => $outcome->status->value === 'error',
        ];
    }
}
