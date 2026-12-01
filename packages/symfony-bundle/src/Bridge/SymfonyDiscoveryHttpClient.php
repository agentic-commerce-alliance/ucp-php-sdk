<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Bridge;

use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Service\DiscoveryHttpClientInterface;
use Ucp\Sdk\Service\DiscoveryHttpResponse;

/**
 * Symfony HttpClient adapter for discovery profile and key directory fetches.
 *
 * Never follows redirects, pins DNS resolution via `resolve`, and stops reading once `$maxBytes`
 * is exceeded.
 */
final class SymfonyDiscoveryHttpClient implements DiscoveryHttpClientInterface
{
    private readonly HttpClientInterface $client;

    public function __construct(?HttpClientInterface $client = null)
    {
        $this->client = $client ?? HttpClient::create();
    }

    public function get(string $uri, array $headers, int $timeoutSeconds, int $maxBytes, array $resolve = []): DiscoveryHttpResponse
    {
        $options = [
            'headers' => $headers,
            'timeout' => $timeoutSeconds,
            'max_duration' => $timeoutSeconds,
            'max_redirects' => 0,
        ];

        if ($resolve !== []) {
            $options['resolve'] = $resolve;
        }

        try {
            $response = $this->client->request('GET', $uri, $options);
            $status = $response->getStatusCode();
            $rawHeaders = $response->getHeaders(false);
            $body = $this->readBoundedBody($response, $maxBytes);
        } catch (UcpProtocolException $failure) {
            throw $failure;
        } catch (\Throwable $failure) {
            throw new UcpProtocolException(ProtocolErrorCode::ProfileUnreachable, sprintf('Could not fetch "%s".', $uri), null, null, [], $failure);
        }

        $flatHeaders = [];

        foreach ($rawHeaders as $name => $values) {
            $flatHeaders[strtolower((string) $name)] = implode(', ', $values);
        }

        return new DiscoveryHttpResponse($status, $flatHeaders, $body);
    }

    private function readBoundedBody(\Symfony\Contracts\HttpClient\ResponseInterface $response, int $maxBytes): string
    {
        $body = '';

        foreach ($this->client->stream($response) as $chunk) {
            if ($chunk->isTimeout()) {
                throw new UcpProtocolException(ProtocolErrorCode::ProfileUnreachable, 'Timed out while reading discovery document.');
            }

            $piece = $chunk->getContent();

            if ($piece === '') {
                continue;
            }

            if (strlen($body) + strlen($piece) > $maxBytes) {
                $response->cancel();

                throw new UcpProtocolException(ProtocolErrorCode::ProfileMalformed, sprintf('Discovery document exceeds the %d-byte limit.', $maxBytes));
            }

            $body .= $piece;
        }

        return $body;
    }
}
