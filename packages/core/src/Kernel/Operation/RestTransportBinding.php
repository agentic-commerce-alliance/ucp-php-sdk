<?php

declare(strict_types=1);

namespace Ucp\Sdk\Kernel\Operation;

use Ucp\Sdk\Domain\Http\HttpResponse;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Internal\Json;
use Ucp\Sdk\Kernel\RequestContext;

/**
 * The REST binding: `/ucp[/<version>]/v1/<path>` routes to the operation that declares that
 * method and path, with the JSON body (or the query string, for GET and DELETE) as its payload.
 */
final class RestTransportBinding implements TransportBindingInterface
{
    private const PREFIX = '#/ucp(?:/\d{4}-\d{2}-\d{2})?/v1(/.*)?$#';

    public function __construct(private readonly OperationRegistry $operations)
    {
    }

    public function transport(): Transport
    {
        return Transport::Rest;
    }

    public function resolve(RequestContext $context): OperationCall
    {
        $request = $context->request;
        $path = (string) parse_url($request->absoluteUri, \PHP_URL_PATH);

        if (preg_match(self::PREFIX, $path, $matches) !== 1) {
            throw new UcpProtocolException(ProtocolErrorCode::EndpointNotFound);
        }

        $match = $this->operations->matchRoute($request->method, $matches[1] ?? '/');

        if ($match === null) {
            throw new UcpProtocolException(ProtocolErrorCode::EndpointNotFound);
        }

        $definition = $match['definition'];
        $readsQuery = in_array(strtoupper($request->method), ['GET', 'DELETE'], true) || ! $definition->hasPayload;
        $payload = $readsQuery ? $request->query : $this->decodeBody($request->body);

        return new OperationCall($definition->name, $payload, $match['params']['id'] ?? null, $match['params']);
    }

    public function render(RequestContext $context, OperationResult $result): HttpResponse
    {
        return $this->json($result->httpStatus, $result->body);
    }

    /**
     * @param array<array-key, mixed> $body
     */
    private function json(int $status, array $body): HttpResponse
    {
        return new HttpResponse($status, ['Content-Type' => 'application/json'], Json::encode($body));
    }

    /**
     * @return array<array-key, mixed>
     */
    private function decodeBody(string $body): array
    {
        if (trim($body) === '') {
            return [];
        }

        try {
            $decoded = json_decode($body, true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new UcpProtocolException(ProtocolErrorCode::ParseError);
        }

        if (! is_array($decoded) || ($decoded !== [] && array_is_list($decoded))) {
            throw new UcpProtocolException(ProtocolErrorCode::InvalidRequest, 'The request body must be a JSON object.');
        }

        return $decoded;
    }
}
