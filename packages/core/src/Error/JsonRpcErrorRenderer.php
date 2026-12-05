<?php

declare(strict_types=1);

namespace Ucp\Sdk\Error;

use Ucp\Sdk\Domain\Http\HttpResponse;
use Ucp\Sdk\Internal\ErrorMessages;
use Ucp\Sdk\Internal\Json;

/**
 * Renders a transport-level failure as a JSON-RPC 2.0 error response.
 *
 * Shape per the JSON-RPC 2.0 specification section 5.1: `jsonrpc` is "2.0", `id` echoes the request
 * id (null when it could not be determined), and `error` carries an integer `code` and a string
 * `message`. `error.data` holds the UCP `code` and `content` (and `continue_url`, `messages`,
 * `retry_after` when present), as `transports/jsonrpc.json` and the UCP error table describe.
 *
 * The HTTP status is the descriptor's, so a gateway that reads only HTTP agrees with one that reads
 * the JSON-RPC body.
 */
final class JsonRpcErrorRenderer
{
    public function render(ProtocolError $error, string|int|null $id = null): HttpResponse
    {
        $descriptor = $error->descriptor;
        $jsonRpcCode = $descriptor->jsonRpcCode;

        if ($jsonRpcCode === null) {
            throw new \LogicException(sprintf('"%s" is a business outcome; it is a JSON-RPC result, not an error.', $descriptor->ucpCode));
        }

        $data = [
            'code' => $descriptor->ucpCode,
            'content' => $error->content,
        ];

        if ($error->continueUrl !== null) {
            $data['continue_url'] = $error->continueUrl;
        }

        if ($error->details !== []) {
            $data['messages'] = ErrorMessages::fromDetails($error);
        }

        if ($descriptor->retryAfterSeconds !== null) {
            $data['retry_after'] = $descriptor->retryAfterSeconds;
        }

        $headers = ['Content-Type' => 'application/json'] + $error->headers;

        if ($descriptor->retryAfterSeconds !== null) {
            $headers['Retry-After'] = (string) $descriptor->retryAfterSeconds;
        }

        return new HttpResponse($descriptor->httpStatus, $headers, Json::encode([
            'jsonrpc' => '2.0',
            'id' => $id,
            'error' => [
                'code' => $jsonRpcCode,
                'message' => $error->content,
                'data' => $data,
            ],
        ]));
    }

    /**
     * A business outcome as a JSON-RPC `result`, never an `error`: the envelope is
     * `structuredContent` with a text mirror in `content` and `isError: true`, the MCP tool-result
     * shape of a failed call. HTTP stays 200.
     *
     * @param array<array-key, mixed> $envelope
     */
    public function renderBusinessOutcome(array $envelope, string|int|null $id = null): HttpResponse
    {
        return new HttpResponse(200, ['Content-Type' => 'application/json'], Json::encode([
            'jsonrpc' => '2.0',
            'id' => $id,
            'result' => [
                'content' => [['type' => 'text', 'text' => Json::encode($envelope)]],
                'structuredContent' => $envelope,
                'isError' => true,
            ],
        ]));
    }
}
