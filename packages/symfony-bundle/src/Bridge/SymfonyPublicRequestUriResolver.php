<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Bridge;

use Symfony\Component\HttpFoundation\Request;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Service\PublicRequestUriResolverInterface;

/**
 * Resolves the public URI a peer signed against, honouring reverse-proxy headers
 * (`Forwarded`, `X-Forwarded-Proto`, `X-Forwarded-Host`, `X-Forwarded-Port`, `X-Forwarded-Prefix`)
 * and configured `RuntimeConfig::$protocol->baseUri` rather than Symfony's internal `$request->getUri()` (#213).
 */
final readonly class SymfonyPublicRequestUriResolver implements PublicRequestUriResolverInterface
{
    public function __construct(
        private ?RuntimeConfig $config = null,
    ) {
    }

    public function resolve(HttpRequest $request): string
    {
        [$scheme, $host, $port, $path, $query] = $this->parseBaseUri($request->absoluteUri);
        $headers = array_change_key_case($request->headers, \CASE_LOWER);
        $forwarded = $this->parseForwarded($headers['forwarded'] ?? null);

        $scheme = strtolower($forwarded['proto'] ?? $this->firstHeaderValue($headers['x-forwarded-proto'] ?? null) ?? $scheme);
        [$host, $port] = $this->resolveHostAndPort($host, $port, $forwarded, $headers);
        $path = $this->applyPathPrefix($path, $this->firstHeaderValue($headers['x-forwarded-prefix'] ?? null));

        return sprintf('%s://%s%s%s%s', $scheme, $host, $this->formatPort($scheme, $port), $path, $query);
    }

    /**
     * Builds the raw absolute URI from a Symfony {@see Request} using the original `REQUEST_URI`
     * server parameter so host-rewritten path prefixes survive untouched.
     */
    public static function rawRequestUri(Request $request): string
    {
        $scheme = $request->getScheme();
        $host = $request->getHttpHost();
        $rawUri = $request->server->get('REQUEST_URI');

        if (is_string($rawUri) && $rawUri !== '') {
            if (str_starts_with($rawUri, 'http://') || str_starts_with($rawUri, 'https://')) {
                return $rawUri;
            }

            return $scheme . '://' . $host . '/' . ltrim($rawUri, '/');
        }

        $query = $request->server->get('QUERY_STRING');
        $suffix = is_string($query) && $query !== '' ? '?' . $query : '';

        return $scheme . '://' . $host . $request->getBaseUrl() . $request->getPathInfo() . $suffix;
    }

    /**
     * @return array{0: string, 1: string, 2: int|null, 3: string, 4: string}
     */
    private function parseBaseUri(string $uri): array
    {
        $parsed = parse_url($uri);

        if (! is_array($parsed)) {
            return ['https', 'localhost', null, '/', ''];
        }

        $scheme = isset($parsed['scheme']) ? strtolower((string) $parsed['scheme']) : 'https';
        $host = isset($parsed['host']) ? (string) $parsed['host'] : 'localhost';
        $port = isset($parsed['port']) ? (int) $parsed['port'] : null;
        $path = isset($parsed['path']) ? (string) $parsed['path'] : '/';
        $query = isset($parsed['query']) && $parsed['query'] !== '' ? '?' . $parsed['query'] : '';

        return [$scheme, $host, $port, $path, $query];
    }

    /**
     * @param array{proto?: string, host?: string} $forwarded
     * @param array<string, string>                $headers
     *
     * @return array{0: string, 1: int|null}
     */
    private function resolveHostAndPort(string $host, ?int $port, array $forwarded, array $headers): array
    {
        $hostHeader = $forwarded['host'] ?? $this->firstHeaderValue($headers['x-forwarded-host'] ?? null);

        if ($hostHeader !== null && $hostHeader !== '') {
            [$host, $port] = $this->splitHostPort($hostHeader);
        }

        $forwardedPort = $this->firstHeaderValue($headers['x-forwarded-port'] ?? null);

        if ($forwardedPort !== null && ctype_digit($forwardedPort)) {
            $port = (int) $forwardedPort;
        }

        return [$host, $port];
    }

    private function applyPathPrefix(string $path, ?string $headerPrefix): string
    {
        $prefix = $headerPrefix ?? $this->configuredBasePath();

        if ($prefix === null || $prefix === '') {
            return $path;
        }

        $normalized = '/' . trim($prefix, '/');

        if ($normalized === '/' || $path === $normalized || str_starts_with($path, $normalized . '/')) {
            return $path;
        }

        return $normalized . '/' . ltrim($path, '/');
    }

    private function configuredBasePath(): ?string
    {
        if ($this->config === null || $this->config->protocol->baseUri === '') {
            return null;
        }

        $basePath = parse_url($this->config->protocol->baseUri, \PHP_URL_PATH);

        return is_string($basePath) && $basePath !== '' ? $basePath : null;
    }

    /**
     * @return array{proto?: string, host?: string}
     */
    private function parseForwarded(?string $header): array
    {
        if ($header === null || trim($header) === '') {
            return [];
        }

        $first = trim(explode(',', $header, 2)[0]);
        $result = [];

        foreach (explode(';', $first) as $part) {
            $segments = explode('=', trim($part), 2);

            if (count($segments) !== 2) {
                continue;
            }

            $key = strtolower(trim($segments[0]));
            $value = trim($segments[1], " \t\"");

            if (($key === 'proto' || $key === 'host') && $value !== '') {
                $result[$key] = $value;
            }
        }

        return $result;
    }

    private function firstHeaderValue(?string $header): ?string
    {
        if ($header === null || trim($header) === '') {
            return null;
        }

        return trim(explode(',', $header, 2)[0]);
    }

    /**
     * @return array{0: string, 1: int|null}
     */
    private function splitHostPort(string $authority): array
    {
        if (str_starts_with($authority, '[')) {
            if (preg_match('/^(\[[^\]]+\])(?::(\d+))?$/', $authority, $matches) === 1) {
                return [$matches[1], isset($matches[2]) ? (int) $matches[2] : null];
            }

            return [$authority, null];
        }

        $parts = explode(':', $authority, 2);

        if (count($parts) === 2 && ctype_digit($parts[1])) {
            return [$parts[0], (int) $parts[1]];
        }

        return [$authority, null];
    }

    private function formatPort(string $scheme, ?int $port): string
    {
        if ($port === null) {
            return '';
        }

        if (($scheme === 'https' && $port === 443) || ($scheme === 'http' && $port === 80)) {
            return '';
        }

        return ':' . $port;
    }
}
