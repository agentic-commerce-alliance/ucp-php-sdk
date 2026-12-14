<?php

declare(strict_types=1);

namespace Ucp\Example\Merchant\Mcp;

use Ucp\Sdk\Domain\Http\HttpResponse;
use Ucp\Sdk\Domain\Http\TransportResponse;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Kernel\Operation\McpTransportBinding;
use Ucp\Sdk\Kernel\Operation\OperationRegistry;
use Ucp\Sdk\Kernel\Operation\ToolDescriptorGenerator;
use Ucp\Sdk\Kernel\Pipeline\PipelineStageInterface;
use Ucp\Sdk\Kernel\Pipeline\StageOrder;
use Ucp\Sdk\Kernel\RequestContext;

/**
 * Answers the MCP session methods, `initialize`, `tools/list` and `notifications/*`, inside the
 * kernel, standing in for the host's own MCP server.
 *
 * It runs after signature verification, so a session method gets the same transport
 * availability, body-size limit, JSON-RPC parsing (`-32700` for a body that is not JSON), version
 * check, `UCP-Agent` profile and signature policy as a `tools/call`: platforms sign every request,
 * and on MCP the signature and `UCP-Agent` are HTTP headers like on REST (`signatures.md`, "When
 * Signatures Apply" and "MCP Transport"). It runs before response signing, so its answers are not
 * signed. `tools/call` passes through to the operation stages; any other method is `-32601`.
 */
final class ReferenceMcpSessionStage implements PipelineStageInterface
{
    public const ORDER = StageOrder::SIGNATURE + 10;

    /** The MCP revision this reference server speaks: Streamable HTTP, 202 for notifications. */
    private const MCP_PROTOCOL_VERSION = '2025-03-26';

    public function __construct(
        private readonly OperationRegistry $operations,
        private readonly ToolDescriptorGenerator $tools,
    ) {
    }

    public function order(): int
    {
        return self::ORDER;
    }

    public function process(RequestContext $context, \Closure $next): TransportResponse
    {
        $method = $context->attribute(RequestContext::ATTR_JSON_RPC_METHOD);

        if ($context->transport !== Transport::Mcp || $method === McpTransportBinding::METHOD) {
            return $next($context);
        }

        if (is_string($method) && str_starts_with($method, 'notifications/')) {
            return new TransportResponse(Transport::Mcp, new HttpResponse(202));
        }

        $result = match ($method) {
            'initialize' => [
                'protocolVersion' => self::MCP_PROTOCOL_VERSION,
                'capabilities' => ['tools' => ['listChanged' => false]],
                'serverInfo' => ['name' => 'ucp-php-sdk-reference-merchant', 'version' => $context->version()->value],
            ],
            'tools/list' => ['tools' => $this->toolList($context)],
            default => throw new UcpProtocolException(ProtocolErrorCode::EndpointNotFound, sprintf('Unknown MCP method "%s".', is_string($method) ? $method : '')),
        };
        $id = $context->attribute(RequestContext::ATTR_JSON_RPC_ID);

        return new TransportResponse(Transport::Mcp, new HttpResponse(200, ['Content-Type' => 'application/json'], json_encode([
            'jsonrpc' => '2.0',
            'id' => is_string($id) || is_int($id) ? $id : null,
            'result' => $result,
        ], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES)));
    }

    /**
     * @return list<array{name: string, description: string, inputSchema: array<string, mixed>}>
     */
    private function toolList(RequestContext $context): array
    {
        $protocol = $context->config->protocol;
        $tools = $this->tools->generate($this->operations, $protocol->enabledCapabilities !== [] ? $protocol->enabledCapabilities : null, $context->version());

        return array_map(
            static fn ($tool): array => ['name' => $tool->name, 'description' => $tool->description, 'inputSchema' => $tool->inputSchema],
            $tools,
        );
    }
}
