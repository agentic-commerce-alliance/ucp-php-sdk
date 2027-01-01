<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Bridge;

use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Ucp\Sdk\Config\WebhookConfig;
use Ucp\Sdk\Domain\Http\HttpResponse;
use Ucp\Sdk\Security\ValidatedProfileUri;
use Ucp\Sdk\Service\WebhookTransportInterface;

/**
 * Symfony HttpClient adapter for signed order webhook delivery.
 *
 * Connects to the SSRF-validated IP via `resolve`, never follows redirects, and caps stored
 * response bytes to `WebhookConfig::$maxResponseBodyBytes`.
 */
final class SymfonyWebhookTransport implements WebhookTransportInterface
{
    private readonly HttpClientInterface $client;

    public function __construct(?HttpClientInterface $client = null)
    {
        $this->client = $client ?? HttpClient::create();
    }

    public function post(ValidatedProfileUri $target, array $headers, string $body, WebhookConfig $config): HttpResponse
    {
        $options = [
            'headers' => $headers,
            'body' => $body,
            'timeout' => $config->timeoutSeconds,
            'max_duration' => $config->timeoutSeconds,
            'max_redirects' => 0,
        ];

        $resolve = $target->resolveMap();

        if ($resolve !== []) {
            $options['resolve'] = $resolve;
        }

        $response = $this->client->request('POST', $target->uri, $options);
        $status = $response->getStatusCode();
        $rawHeaders = $response->getHeaders(false);
        $responseBody = '';

        foreach ($this->client->stream($response) as $chunk) {
            if ($chunk->isTimeout()) {
                throw new \RuntimeException('Webhook response timed out.');
            }

            $piece = $chunk->getContent();

            if ($piece === '') {
                continue;
            }

            $remaining = $config->maxResponseBodyBytes - strlen($responseBody);

            if ($remaining <= 0) {
                $response->cancel();
                break;
            }

            $responseBody .= substr($piece, 0, $remaining);
        }

        $flatHeaders = [];

        foreach ($rawHeaders as $name => $values) {
            $flatHeaders[strtolower((string) $name)] = implode(', ', $values);
        }

        return new HttpResponse($status, $flatHeaders, $responseBody);
    }
}
