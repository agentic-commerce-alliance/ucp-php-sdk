<?php

declare(strict_types=1);

namespace Ucp\Sdk\Kernel\Operation;

use Ucp\Sdk\Domain\Http\HttpResponse;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Internal\Json;
use Ucp\Sdk\Internal\Uuid7;
use Ucp\Sdk\Internal\WireJson;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Service\ClockInterface;
use Ucp\Sdk\Service\SystemClock;

/**
 * A2A JSON-RPC 2.0 transport binding (`message/send` with structured UCP data parts).
 *
 * Maps inbound `message/send` requests carrying a UCP action in a data part onto registered
 * {@see OperationDefinition}s, and renders results as a JSON-RPC 2.0 success response carrying
 * an A2A agent Message (`schemas/transports/a2a_message.json#/$defs/message_response`).
 *
 * A message with natural-language text and no action is valid A2A, so it gets an agent Message
 * naming the actions instead of an error.
 */
final class A2aTransportBinding implements DirectReplyBindingInterface
{
    private const PAYLOAD_KEYS = ['a2a.ucp.payload', 'payload', 'a2a.ucp.checkout', 'a2a.ucp.cart', 'a2a.ucp.catalog', 'a2a.ucp.order'];
    private const RESOURCE_ID_KEYS = ['id', 'checkout_id', 'cart_id', 'order_id', 'product_id'];

    public function __construct(
        private readonly OperationRegistry $operations,
        private readonly ClockInterface $clock = new SystemClock(),
    ) {
    }

    /**
     * The URI that activates UCP on an A2A message, the release's versioned reference URI
     * (`a2a_message.json#/$defs/extension`). The agent card advertises it, and a request naming
     * extensions must name exactly this one.
     */
    public static function extensionUri(UcpProtocolVersion $version): string
    {
        return sprintf('https://ucp.dev/%s/specification/reference', $version->value);
    }

    public function transport(): Transport
    {
        return Transport::A2a;
    }

    public function directReply(RequestContext $context): ?HttpResponse
    {
        if (! $this->extensionsAccepted($context)) {
            return null;
        }

        try {
            $envelope = $this->decodeEnvelope($context->request->body);
        } catch (UcpProtocolException) {
            return null;
        }

        $parts = $this->messageParts($envelope->params ?? null);

        if (($envelope->method ?? null) !== 'message/send' || $parts === null || $this->actionData($parts) !== null || ! $this->hasText($parts)) {
            return null;
        }

        $actions = array_map(
            static fn (OperationDefinition $definition): string => $definition->a2aActions[0] ?? $definition->name,
            $this->operations->servedDefinitions($context->version(), $context->config->protocol->enabledCapabilities),
        );

        return $this->agentMessage($context, [[
            'kind' => 'text',
            'text' => sprintf('This agent acts on structured UCP requests. Send a data part whose "a2a.ucp.action" is one of: %s.', implode(', ', $actions)),
        ]]);
    }

    public function resolve(RequestContext $context): OperationCall
    {
        if (! $this->extensionsAccepted($context)) {
            throw new UcpProtocolException(ProtocolErrorCode::InvalidRequest, 'X-A2A-Extensions does not reference a supported UCP extension URI.');
        }

        $envelope = $this->decodeEnvelope($context->request->body);
        $method = $envelope->method ?? null;

        if ($method !== 'message/send') {
            throw new UcpProtocolException(ProtocolErrorCode::EndpointNotFound, sprintf('Unsupported A2A method "%s"; expected "message/send".', is_string($method) ? $method : ''));
        }

        $data = $this->extractActionData($envelope->params ?? null);
        $fields = WireJson::objectToArray($data);
        $action = $this->actionName($fields);
        $definition = $this->operations->byA2aAction($action) ?? $this->operations->get($action);

        if ($definition === null) {
            throw new UcpProtocolException(ProtocolErrorCode::EndpointNotFound, sprintf('Unknown A2A action "%s".', $action));
        }

        $wirePayload = $this->extractPayload($data);
        $payload = WireJson::objectToArray($wirePayload);

        return new OperationCall($definition->name, $payload, $this->extractResourceId($fields, $payload), [], $wirePayload);
    }

    public function render(RequestContext $context, OperationResult $result): HttpResponse
    {
        return $this->agentMessage($context, [[
            'kind' => 'data',
            'data' => [
                'a2a.ucp.response' => $result->body,
            ],
        ]]);
    }

    /**
     * True when the request names no extensions, or names this release's UCP extension URI as one
     * member of the comma-separated `X-A2A-Extensions` list. A URI that merely starts like it, or
     * one for another release, does not activate UCP.
     */
    private function extensionsAccepted(RequestContext $context): bool
    {
        $extensions = $context->header('X-A2A-Extensions');

        if ($extensions === null || trim($extensions) === '') {
            return true;
        }

        return in_array(self::extensionUri($context->version()), array_map(trim(...), explode(',', $extensions)), true);
    }

    /**
     * @param list<array<string, mixed>> $parts
     */
    private function agentMessage(RequestContext $context, array $parts): HttpResponse
    {
        $id = $context->attribute(RequestContext::ATTR_JSON_RPC_ID);
        $id = is_string($id) || is_int($id) ? $id : null;
        $now = $this->clock->now();
        $contextId = $this->extractContextId($context->request->body) ?? Uuid7::generate($now);

        return new HttpResponse(200, ['Content-Type' => 'application/json'], Json::encode([
            'jsonrpc' => '2.0',
            'id' => $id,
            'result' => [
                'role' => 'agent',
                'kind' => 'message',
                'messageId' => Uuid7::generate($now),
                'contextId' => $contextId,
                'parts' => $parts,
            ],
        ]));
    }

    private function decodeEnvelope(string $raw): \stdClass
    {
        try {
            $decoded = WireJson::decode($raw);
        } catch (\JsonException) {
            throw new UcpProtocolException(ProtocolErrorCode::ParseError, 'A2A request body is not valid JSON.');
        }

        if (! $decoded instanceof \stdClass) {
            throw new UcpProtocolException(ProtocolErrorCode::InvalidRequest, 'A2A request body must be a JSON object.');
        }

        return $decoded;
    }

    private function extractActionData(mixed $params): \stdClass
    {
        $parts = $this->messageParts($params) ?? throw new UcpProtocolException(ProtocolErrorCode::InvalidRequest, 'A2A "message/send" requires params.message.parts.');

        return $this->actionData($parts) ?? throw new UcpProtocolException(ProtocolErrorCode::InvalidRequest, 'A2A message contains no data part with an "action" or "a2a.ucp.action" key.');
    }

    /**
     * @return array<mixed>|null
     */
    private function messageParts(mixed $params): ?array
    {
        $message = $params instanceof \stdClass ? $params->message ?? null : null;
        $parts = $message instanceof \stdClass ? $message->parts ?? null : null;

        return is_array($parts) ? $parts : null;
    }

    /**
     * @param array<mixed> $parts
     */
    private function actionData(array $parts): ?\stdClass
    {
        foreach ($parts as $part) {
            $data = $part instanceof \stdClass ? $part->data ?? null : null;

            if ($data instanceof \stdClass && (is_string($data->{'a2a.ucp.action'} ?? null) || is_string($data->action ?? null))) {
                return $data;
            }
        }

        return null;
    }

    /**
     * @param array<mixed> $parts
     */
    private function hasText(array $parts): bool
    {
        foreach ($parts as $part) {
            $text = $part instanceof \stdClass ? $part->text ?? null : null;

            if (is_string($text) && trim($text) !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private function actionName(array $data): string
    {
        $action = $data['a2a.ucp.action'] ?? $data['action'] ?? '';

        if (! is_string($action) || trim($action) === '') {
            throw new UcpProtocolException(ProtocolErrorCode::InvalidRequest, 'A2A action name must be a non-empty string.');
        }

        return trim($action);
    }

    /**
     * The first payload key holding an object, else the data part without its action keys.
     */
    private function extractPayload(\stdClass $data): \stdClass
    {
        foreach (self::PAYLOAD_KEYS as $key) {
            if (($data->{$key} ?? null) instanceof \stdClass) {
                return $data->{$key};
            }
        }

        $payload = clone $data;
        unset($payload->{'a2a.ucp.action'}, $payload->action, $payload->{'a2a.ucp.idempotency_key'});

        return $payload;
    }

    /**
     * @param array<array-key, mixed> $data
     * @param array<array-key, mixed> $payload
     */
    private function extractResourceId(array $data, array $payload): ?string
    {
        foreach (self::RESOURCE_ID_KEYS as $key) {
            if (is_string($data[$key] ?? null) && $data[$key] !== '') {
                return $data[$key];
            }

            if (is_string($payload[$key] ?? null) && $payload[$key] !== '') {
                return $payload[$key];
            }
        }

        return null;
    }

    private function extractContextId(string $raw): ?string
    {
        $decoded = json_decode($raw, true);

        if (! is_array($decoded) || ! is_array($decoded['params'] ?? null) || ! is_array($decoded['params']['message'] ?? null)) {
            return null;
        }

        $contextId = $decoded['params']['message']['contextId'] ?? null;

        return is_string($contextId) && $contextId !== '' ? $contextId : null;
    }
}
