<?php

declare(strict_types=1);

namespace Ucp\Sdk\Kernel\Pipeline;

use Ucp\Sdk\Domain\Http\TransportResponse;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Error\JsonRpcErrorRenderer;
use Ucp\Sdk\Error\ProtocolErrorCatalog;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Kernel\Operation\McpTransportBinding;
use Ucp\Sdk\Kernel\RequestContext;

/**
 * Extracts the JSON-RPC 2.0 request `id` (and validates basic JSON-RPC framing) early for
 * JSON-RPC transports (A2A and MCP) so that failures in downstream stages echo the request id.
 * The request's `method` is kept as {@see RequestContext::ATTR_JSON_RPC_METHOD}, so a later stage
 * that answers a non-operation method (an MCP session method, say) does not decode the body again.
 *
 * For an MCP `tools/call` it also lifts the UCP binding's `arguments.meta` into request
 * attributes: `idempotency-key` and `ucp-agent.profile` are the MCP spelling of the
 * `Idempotency-Key` and `UCP-Agent` headers, and the stages that read those headers fall back to
 * these attributes. For an A2A `message/send` the message's `messageId` becomes the idempotency
 * key: the A2A binding names it for detecting platform retries (`shopping/checkout/a2a.md`,
 * "Request Idempotency"), and a retry resends the same message.
 */
final class JsonRpcEnvelopeStage implements PipelineStageInterface
{
    public const ORDER = 250;

    public function __construct(
        private readonly JsonRpcErrorRenderer $errors = new JsonRpcErrorRenderer(),
    ) {
    }

    public function order(): int
    {
        return self::ORDER;
    }

    public function process(RequestContext $context, \Closure $next): TransportResponse
    {
        if ($context->transport !== Transport::A2a && $context->transport !== Transport::Mcp) {
            return $next($context);
        }

        $decoded = $this->decode($context->request->body);
        $id = $this->id($decoded);
        $context = $context->withAttribute(RequestContext::ATTR_JSON_RPC_ID, $id);

        if (($decoded['jsonrpc'] ?? null) !== '2.0' || ! is_string($decoded['method'] ?? null) || $decoded['method'] === '') {
            // Rendered here rather than thrown: the kernel renders a throw with the context this
            // stage received, which does not know the id yet.
            $error = ProtocolErrorCatalog::resolve(new UcpProtocolException(ProtocolErrorCode::InvalidRequest, 'JSON-RPC request must declare "jsonrpc": "2.0" and a non-empty "method".'));

            return new TransportResponse($context->transport, $this->errors->render($error, $id));
        }

        $context = $context->withAttribute(RequestContext::ATTR_JSON_RPC_METHOD, $decoded['method']);

        return $next($context->transport === Transport::Mcp ? $this->withMcpMeta($context, $decoded) : $this->withA2aMessageId($context, $decoded));
    }

    /**
     * @return array<array-key, mixed>
     */
    private function decode(string $raw): array
    {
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

        return $decoded;
    }

    /**
     * @param array<array-key, mixed> $request
     */
    private function id(array $request): string|int|null
    {
        $id = $request['id'] ?? null;

        if ($id !== null && ! is_string($id) && ! is_int($id)) {
            throw new UcpProtocolException(ProtocolErrorCode::InvalidRequest, 'JSON-RPC "id" must be a string, integer, or null.');
        }

        return $id;
    }

    /**
     * @param array<array-key, mixed> $request
     */
    private function withA2aMessageId(RequestContext $context, array $request): RequestContext
    {
        $params = $request['method'] === 'message/send' ? ($request['params'] ?? null) : null;
        $message = is_array($params) ? ($params['message'] ?? null) : null;
        $messageId = is_array($message) ? ($message['messageId'] ?? null) : null;

        return is_string($messageId) && trim($messageId) !== '' ? $context->withAttribute(RequestContext::ATTR_IDEMPOTENCY_KEY, $messageId) : $context;
    }

    /**
     * @param array<array-key, mixed> $request
     */
    private function withMcpMeta(RequestContext $context, array $request): RequestContext
    {
        $params = $request['params'] ?? null;
        $arguments = $request['method'] === McpTransportBinding::METHOD && is_array($params) ? ($params['arguments'] ?? null) : null;
        $meta = is_array($arguments) ? ($arguments['meta'] ?? null) : null;

        if (! is_array($meta)) {
            return $context;
        }

        $key = $meta['idempotency-key'] ?? null;

        if (is_string($key) && $key !== '') {
            $context = $context->withAttribute(RequestContext::ATTR_IDEMPOTENCY_KEY, $key);
        }

        $agent = $meta['ucp-agent'] ?? null;
        $profile = is_array($agent) ? ($agent['profile'] ?? null) : null;

        if (is_string($profile) && $profile !== '') {
            $context = $context->withAttribute(RequestContext::ATTR_AGENT_PROFILE_URI, $profile);
        }

        return $context;
    }
}
