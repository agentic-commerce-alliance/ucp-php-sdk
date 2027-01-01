<?php

declare(strict_types=1);

namespace Ucp\Sdk\Internal\Discovery;

use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Service\DiscoveryHttpClientInterface;
use Ucp\Sdk\Service\DiscoveryHttpResponse;

/**
 * The default discovery client. Core may use only PHP and its declared extensions, so this uses
 * PHP's HTTP stream wrapper rather than curl or a Composer client; the bundle replaces it with
 * Symfony's HttpClient.
 *
 * Redirects are never followed, TLS peers are verified, and when the safety check pinned an
 * address the connection goes to that address with the original host kept for SNI, certificate
 * verification and the `Host` header.
 *
 * @internal
 */
final class StreamDiscoveryHttpClient implements DiscoveryHttpClientInterface
{
    public function get(string $uri, array $headers, int $timeoutSeconds, int $maxBytes, array $resolve = []): DiscoveryHttpResponse
    {
        $parts = parse_url($uri);
        $host = is_array($parts) ? strtolower((string) ($parts['host'] ?? '')) : '';

        if ($host === '') {
            throw new UcpProtocolException(ProtocolErrorCode::ProfileUnreachable, 'The profile URI has no host.');
        }

        $target = $uri;
        $ssl = ['verify_peer' => true, 'verify_peer_name' => true];

        if (isset($resolve[$host])) {
            $port = isset($parts['port']) ? ':' . $parts['port'] : '';
            $target = $this->pinnedTarget($parts, $resolve[$host], $port);
            $headers['Host'] = $host . $port;
            $ssl += ['peer_name' => $host, 'SNI_enabled' => true, 'SNI_server_name' => $host];
        }

        return $this->read($this->open($target, $headers, $ssl, $timeoutSeconds), $maxBytes);
    }

    /**
     * The URI with its host replaced by the pinned address, so the connection cannot be re-resolved.
     *
     * @param array{scheme?: string, path?: string, query?: string} $parts
     */
    private function pinnedTarget(array $parts, string $address, string $port): string
    {
        $address = str_contains($address, ':') ? '[' . $address . ']' : $address;

        return sprintf('%s://%s%s%s%s', $parts['scheme'] ?? 'https', $address, $port, $parts['path'] ?? '/', isset($parts['query']) ? '?' . $parts['query'] : '');
    }

    /**
     * @param array<string, string> $headers
     * @param array<string, mixed>  $ssl
     *
     * @return resource
     */
    private function open(string $target, array $headers, array $ssl, int $timeoutSeconds)
    {
        $lines = [];

        foreach ($headers as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }

        $context = stream_context_create([
            'http' => ['method' => 'GET', 'header' => implode("\r\n", $lines), 'follow_location' => 0, 'ignore_errors' => true, 'timeout' => $timeoutSeconds],
            'ssl' => $ssl,
        ]);

        $handle = @fopen($target, 'rb', false, $context);

        if ($handle === false) {
            throw new UcpProtocolException(ProtocolErrorCode::ProfileUnreachable, 'The profile could not be fetched.');
        }

        return $handle;
    }

    /**
     * @param resource $handle
     */
    private function read($handle, int $maxBytes): DiscoveryHttpResponse
    {
        try {
            $body = stream_get_contents($handle, $maxBytes + 1);
            $wrapper = stream_get_meta_data($handle)['wrapper_data'] ?? [];
        } finally {
            fclose($handle);
        }

        if ($body === false) {
            throw new UcpProtocolException(ProtocolErrorCode::ProfileUnreachable, 'The profile response could not be read.');
        }

        if (strlen($body) > $maxBytes) {
            throw new UcpProtocolException(ProtocolErrorCode::ProfileMalformed, 'The profile response is larger than the allowed size.');
        }

        return $this->response(is_array($wrapper) ? $wrapper : [], $body);
    }

    /**
     * @param array<int|string, mixed> $wrapper
     */
    private function response(array $wrapper, string $body): DiscoveryHttpResponse
    {
        $status = 0;
        $headers = [];

        foreach ($wrapper as $line) {
            if (! is_string($line)) {
                continue;
            }

            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $matches) === 1) {
                $status = (int) $matches[1];
                $headers = [];

                continue;
            }

            $separator = strpos($line, ':');

            if ($separator !== false) {
                $headers[strtolower(trim(substr($line, 0, $separator)))] = trim(substr($line, $separator + 1));
            }
        }

        if ($status === 0) {
            throw new UcpProtocolException(ProtocolErrorCode::ProfileUnreachable, 'The profile server sent no HTTP status.');
        }

        return new DiscoveryHttpResponse($status, $headers, $body);
    }
}
