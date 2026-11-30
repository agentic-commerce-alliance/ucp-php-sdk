<?php

declare(strict_types=1);

namespace Ucp\Sdk\Kernel\Pipeline;

use Ucp\Sdk\Domain\Http\TransportResponse;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Kernel\RequestContext;

/**
 * Extracts the JSON-RPC 2.0 request `id` (and validates basic JSON-RPC framing) early for
 * JSON-RPC transports (A2A and MCP) so that failures in downstream stages echo the request id.
 */
final class JsonRpcEnvelopeStage implements PipelineStageInterface
{
    public const ORDER = 250;

    public function order(): int
    {
        return self::ORDER;
    }

    public function process(RequestContext $context, \Closure $next): TransportResponse
    {
        if ($context->transport !== Transport::A2a && $context->transport !== Transport::Mcp) {
            return $next($context);
        }

        $raw = $context->request->body;

        if (trim($raw) === '') {
            throw new UcpProtocolException(ProtocolErrorCode::InvalidRequest, 'JSON-RPC request body must not be empty.');
        }

        try {
            $decoded = json_decode($raw, true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new UcpProtocolException(ProtocolErrorCode::ParseError, 'Request body is not valid JSON.');
        }

        if (! is_array($decoded) || array_is_list($decoded)) {
            throw new UcpProtocolException(ProtocolErrorCode::InvalidRequest, 'JSON-RPC request must be a JSON object.');
        }

        $id = $decoded['id'] ?? null;

        if ($id !== null && ! is_string($id) && ! is_int($id)) {
            throw new UcpProtocolException(ProtocolErrorCode::InvalidRequest, 'JSON-RPC "id" must be a string, integer, or null.');
        }

        $context = $context->withAttribute(RequestContext::ATTR_JSON_RPC_ID, $id);

        if (($decoded['jsonrpc'] ?? null) !== '2.0' || ! is_string($decoded['method'] ?? null) || $decoded['method'] === '') {
            throw new UcpProtocolException(ProtocolErrorCode::InvalidRequest, 'JSON-RPC request must declare "jsonrpc": "2.0" and a non-empty "method".');
        }

        return $next($context);
    }
}
