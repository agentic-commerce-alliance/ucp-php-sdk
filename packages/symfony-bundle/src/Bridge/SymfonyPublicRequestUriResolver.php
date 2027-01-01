<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Bridge;

use Symfony\Component\HttpFoundation\Request;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Service\PublicRequestUriResolverInterface;

/**
 * Resolves the public URI a peer signed against.
 *
 * Proxy headers count only when Symfony trusts the proxy that sent them: {@see rawRequestUri()} takes
 * scheme, host, port and `X-Forwarded-Prefix` from Symfony's trusted-proxy-aware getters, so a host
 * behind a reverse proxy configures `framework.trusted_proxies` and `framework.trusted_headers`. This
 * resolver reads no forwarded header itself; it only adds the path of the configured
 * `RuntimeConfig::$protocol->baseUri` when the request path lacks it (#213).
 */
final class SymfonyPublicRequestUriResolver implements PublicRequestUriResolverInterface
{
    public function __construct(
        private readonly ?RuntimeConfig $config = null,
    ) {
    }

    public function resolve(HttpRequest $request): string
    {
        [$scheme, $host, $port, $path, $query] = $this->parseBaseUri($request->absoluteUri);
        $path = self::prefixed($path, $this->configuredBasePath());

        return sprintf('%s://%s%s%s%s', $scheme, $host, $this->formatPort($scheme, $port), $path, $query);
    }

    /**
     * Builds the absolute URI from a Symfony {@see Request} using the original `REQUEST_URI`
     * server parameter so host-rewritten path prefixes survive untouched. Scheme, host, port and a
     * forwarded path prefix come from a proxy only when Symfony trusts it for that header.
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

            return $scheme . '://' . $host . self::prefixed('/' . ltrim($rawUri, '/'), self::trustedPrefix($request));
        }

        $query = $request->server->get('QUERY_STRING');
        $suffix = is_string($query) && $query !== '' ? '?' . $query : '';

        // getBaseUrl() already carries a trusted X-Forwarded-Prefix.
        return $scheme . '://' . $host . $request->getBaseUrl() . $request->getPathInfo() . $suffix;
    }

    /**
     * The `X-Forwarded-Prefix` Symfony itself would honour in `getBaseUrl()`: only from a trusted
     * proxy, and only when that header is in the trusted header set.
     */
    private static function trustedPrefix(Request $request): ?string
    {
        if ((Request::getTrustedHeaderSet() & Request::HEADER_X_FORWARDED_PREFIX) === 0 || ! $request->isFromTrustedProxy()) {
            return null;
        }

        $header = $request->headers->get('X-Forwarded-Prefix');

        return $header === null ? null : trim(explode(',', $header, 2)[0]);
    }

    private static function prefixed(string $path, ?string $prefix): string
    {
        if ($prefix === null || $prefix === '') {
            return $path;
        }

        $normalized = '/' . trim($prefix, '/');

        if ($normalized === '/' || $path === $normalized || str_starts_with($path, $normalized . '/')) {
            return $path;
        }

        return $normalized . '/' . ltrim($path, '/');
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

    private function configuredBasePath(): ?string
    {
        if ($this->config === null || $this->config->protocol->baseUri === '') {
            return null;
        }

        $basePath = parse_url($this->config->protocol->baseUri, \PHP_URL_PATH);

        return is_string($basePath) && $basePath !== '' ? $basePath : null;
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
