<?php

declare(strict_types=1);

namespace Ucp\Sdk\Kernel\Operation;

use Ucp\Sdk\Domain\Http\HttpResponse;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpResponseStatus;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Internal\Json;
use Ucp\Sdk\Internal\WireJson;
use Ucp\Sdk\Kernel\RequestContext;

/**
 * MCP transport binding: `tools/call` per the UCP MCP binding (the pinned `mcp.openrpc.json` files).
 *
 * `params.name` selects the operation by {@see OperationDefinition::$toolName}. From
 * `params.arguments` the binding takes `id` and the body under the operation's
 * {@see OperationDefinition::$toolArgument}; `meta` is read earlier, by
 * {@see \Ucp\Sdk\Kernel\Pipeline\JsonRpcEnvelopeStage}. The result carries the UCP response in
 * `structuredContent` and mirrors it as serialized JSON in `content`.
 *
 * MCP session methods (`initialize`, `tools/list`, notifications) are not operations and stay
 * with the host's MCP server; this binding answers them with "method not found".
 */
final readonly class McpTransportBinding implements TransportBindingInterface
{
    public const METHOD = 'tools/call';

    public function __construct(private OperationRegistry $operations)
    {
    }

    public function transport(): Transport
    {
        return Transport::Mcp;
    }

    public function resolve(RequestContext $context): OperationCall
    {
        $envelope = self::decodeObject($context->request->body);
        $method = $envelope->method ?? null;

        if ($method !== self::METHOD) {
            throw new UcpProtocolException(ProtocolErrorCode::EndpointNotFound, sprintf('Unsupported MCP method "%s"; expected "%s".', is_string($method) ? $method : '', self::METHOD));
        }

        $params = $envelope->params ?? null;
        $name = $params instanceof \stdClass ? ($params->name ?? null) : null;

        if (! is_string($name) || $name === '') {
            throw new UcpProtocolException(ProtocolErrorCode::InvalidRequest, 'tools/call needs a tool "name".');
        }

        $definition = $this->operations->byToolName($name) ?? throw new UcpProtocolException(ProtocolErrorCode::InvalidRequest, sprintf('Unknown tool "%s".', $name));
        $arguments = $params->arguments ?? new \stdClass();

        if (! $arguments instanceof \stdClass) {
            throw new UcpProtocolException(ProtocolErrorCode::InvalidRequest, 'tools/call "arguments" must be an object.');
        }

        $id = $definition->takesId() ? self::id($arguments, $name) : null;
        $payload = $definition->hasPayload ? $arguments->{$definition->toolArgument} ?? null : new \stdClass();

        if (! $payload instanceof \stdClass) {
            throw new UcpProtocolException(ProtocolErrorCode::InvalidRequest, sprintf('Tool "%s" needs an object "%s" argument.', $name, $definition->toolArgument));
        }

        return new OperationCall($definition->name, WireJson::objectToArray($payload), $id, $id !== null ? ['id' => $id] : [], $payload);
    }

    public function render(RequestContext $context, OperationResult $result): HttpResponse
    {
        $id = $context->attribute(RequestContext::ATTR_JSON_RPC_ID);
        $toolResult = [
            'structuredContent' => $result->body,
            'content' => [['type' => 'text', 'text' => Json::encode($result->body)]],
        ];

        if ($result->status === UcpResponseStatus::Error) {
            $toolResult['isError'] = true;
        }

        return new HttpResponse(200, ['Content-Type' => 'application/json'], Json::encode([
            'jsonrpc' => '2.0',
            'id' => is_string($id) || is_int($id) ? $id : null,
            'result' => $toolResult,
        ]));
    }

    private static function id(\stdClass $arguments, string $tool): string
    {
        $id = $arguments->id ?? null;

        if (! is_string($id) || $id === '') {
            throw new UcpProtocolException(ProtocolErrorCode::InvalidRequest, sprintf('Tool "%s" needs an "id" argument.', $tool));
        }

        return $id;
    }

    private static function decodeObject(string $raw): \stdClass
    {
        try {
            $decoded = WireJson::decode($raw);
        } catch (\JsonException) {
            throw new UcpProtocolException(ProtocolErrorCode::ParseError, 'MCP request body is not valid JSON.');
        }

        if (! $decoded instanceof \stdClass) {
            throw new UcpProtocolException(ProtocolErrorCode::InvalidRequest, 'MCP request body must be a JSON object.');
        }

        return $decoded;
    }
}
