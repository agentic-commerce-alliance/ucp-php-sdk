<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Controller;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Error\ProtocolErrorCatalog;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\RestErrorRenderer;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Internal\Json;
use Ucp\Sdk\Service\PublicRequestUriResolverInterface;
use Ucp\Sdk\Service\RuntimeConfigResolverInterface;
use Ucp\Sdk\Symfony\Bridge\EmbeddedPageRendererInterface;
use Ucp\Sdk\Symfony\Bridge\OriginMatcher;
use Ucp\Sdk\Symfony\Bridge\SymfonyHttpBridge;

/**
 * Spec-compliant Embedded Checkout / Cart / Payment-Action controller (#263, #275):
 * - Always emits `Content-Security-Policy: frame-ancestors 'self' <allowed origins>` regardless of
 *   whether the browser sent an `Origin` header, and never emits `X-Frame-Options`.
 * - Enforces CORS allowlist when `Origin` is present (`403` for disallowed origins).
 * - Resolves self/REST links via {@see PublicRequestUriResolverInterface} (zero `$request->getUri()`).
 */
final readonly class EmbeddedController
{
    /**
     * @param iterable<EmbeddedPageRendererInterface> $renderers
     */
    public function __construct(
        private RuntimeConfigResolverInterface $configs,
        private PublicRequestUriResolverInterface $uris,
        private RestErrorRenderer $restErrors,
        private iterable $renderers = [],
    ) {
    }

    public function handle(string $type, string $id, Request $request, ?string $_ucp_version = null): Response
    {
        $http = SymfonyHttpBridge::toSdkRequest($request, false);
        $config = $this->configs->resolve($http);
        $version = $_ucp_version !== null ? UcpProtocolVersion::tryFrom($_ucp_version) : $config->protocol->primaryVersion;

        if (! $config->transport->isEnabled(Transport::Embedded) || $version === null || ! $config->protocol->serves($version)) {
            $error = ProtocolErrorCatalog::resolve(new UcpProtocolException(ProtocolErrorCode::EndpointNotFound));

            return SymfonyHttpBridge::toSymfonyResponse($this->restErrors->render($error));
        }

        $allowedOrigins = $this->allowedOrigins($config);
        $origin = $request->headers->get('Origin');

        if ($origin !== null && trim($origin) !== '' && ! OriginMatcher::matches($origin, $allowedOrigins)) {
            $denied = new Response(
                Json::encode([
                    'code' => 'origin_not_allowed',
                    'content' => 'Origin is not allowlisted for embedded access.',
                ]),
                Response::HTTP_FORBIDDEN,
                ['Content-Type' => 'application/json'],
            );

            return $this->applySecurityHeaders($denied, $allowedOrigins, null);
        }

        $verifiedOrigin = ($origin !== null && trim($origin) !== '') ? trim($origin) : null;

        if (strtoupper($request->getMethod()) === 'OPTIONS') {
            return $this->applySecurityHeaders(new Response('', Response::HTTP_NO_CONTENT), $allowedOrigins, $verifiedOrigin);
        }

        foreach ($this->renderers as $renderer) {
            $custom = $renderer->render($type, $id, $request);

            if ($custom instanceof Response) {
                return $this->applySecurityHeaders($custom, $allowedOrigins, $verifiedOrigin);
            }
        }

        $publicUri = $this->uris->resolve($http);
        $base = rtrim($config->protocol->baseUri, '/');
        $versionPrefix = $version === $config->protocol->primaryVersion ? '' : '/' . $version->value;
        $restLink = match ($type) {
            'cart' => $base . '/ucp' . $versionPrefix . '/v1/carts/' . rawurlencode($id),
            default => $base . '/ucp' . $versionPrefix . '/v1/checkout-sessions/' . rawurlencode($id),
        };

        $response = new Response(
            Json::encode([
                'type' => $type,
                'id' => $id,
                'mode' => 'embedded',
                'version' => $version->value,
                'handshake' => [
                    'postMessage' => true,
                    'channel' => 'ucp.embedded',
                    'targetOrigin' => $verifiedOrigin ?? $base,
                ],
                'links' => [
                    'self' => $publicUri,
                    'rest' => $restLink,
                ],
            ]),
            Response::HTTP_OK,
            ['Content-Type' => 'application/json'],
        );

        return $this->applySecurityHeaders($response, $allowedOrigins, $verifiedOrigin);
    }

    /**
     * @return list<string>
     */
    private function allowedOrigins(RuntimeConfig $config): array
    {
        if ($config->transport->allowedEmbeddedOrigins !== []) {
            return $config->transport->allowedEmbeddedOrigins;
        }

        return $config->security->allowedAgentDomains;
    }

    /**
     * @param list<string> $allowedOrigins
     */
    private function applySecurityHeaders(Response $response, array $allowedOrigins, ?string $verifiedOrigin): Response
    {
        $response->headers->remove('X-Frame-Options');
        $response->headers->set('Content-Security-Policy', OriginMatcher::frameAncestorsPolicy($allowedOrigins));
        $response->headers->set('Vary', 'Origin');

        if ($verifiedOrigin !== null) {
            $response->headers->set('Access-Control-Allow-Origin', $verifiedOrigin);
            $response->headers->set('Access-Control-Allow-Methods', 'GET, OPTIONS');
            $response->headers->set('Access-Control-Allow-Headers', 'Content-Type, Authorization, UCP-Agent, Signature, Signature-Input, Content-Digest');
        }

        return $response;
    }
}
