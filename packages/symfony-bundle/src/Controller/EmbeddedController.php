<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Controller;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Error\RestErrorRenderer;
use Ucp\Sdk\Internal\Json;
use Ucp\Sdk\Service\PublicRequestUriResolverInterface;
use Ucp\Sdk\Service\RuntimeConfigResolverInterface;
use Ucp\Sdk\Symfony\Bridge\EmbeddedPageRendererInterface;
use Ucp\Sdk\Symfony\Bridge\OriginMatcher;
use Ucp\Sdk\Symfony\Bridge\SymfonyHttpBridge;

/**
 * Spec-compliant Embedded Checkout / Cart / Payment-Action controller (#263, #275):
 * - Always emits `Content-Security-Policy: frame-ancestors 'self' <frame ancestors>` regardless of
 *   whether the browser sent an `Origin` header, and never emits `X-Frame-Options`. The frame
 *   ancestors are `transport.embedded_frame_ancestors`, else the allowed origins below.
 * - A refusal before the runtime configuration is known (transport off, version not served) sends
 *   `Content-Security-Policy: frame-ancestors 'none'`, since no frame ancestors are configured yet.
 * - Enforces CORS allowlist when `Origin` is present (`403` for disallowed origins).
 * - Sends `Cache-Control: no-store, private`, `Referrer-Policy: no-referrer` and
 *   `X-Robots-Tag: noindex, nofollow` on every response, refusals included: the page URL carries
 *   the cart or checkout id and the host's `ec_auth` token, and the page shows buyer data.
 * - Resolves self/REST links via {@see PublicRequestUriResolverInterface} (zero `$request->getUri()`).
 */
final class EmbeddedController
{
    /**
     * @param iterable<EmbeddedPageRendererInterface> $renderers
     */
    public function __construct(
        private readonly RuntimeConfigResolverInterface $configs,
        private readonly PublicRequestUriResolverInterface $uris,
        private readonly RestErrorRenderer $restErrors,
        private readonly SymfonyHttpBridge $bridge,
        private readonly iterable $renderers = [],
    ) {
    }

    public function handle(string $type, string $id, Request $request, ?string $_ucp_version = null): Response
    {
        $resolved = ResolvedRequest::resolve($request, $_ucp_version, Transport::Embedded, $this->bridge, $this->configs);

        if (! $resolved instanceof ResolvedRequest) {
            return $this->applyRefusalHeaders(ResolvedRequest::error($this->restErrors, $resolved));
        }

        [$config, $version] = [$resolved->config, $resolved->version];

        $allowedOrigins = $this->allowedOrigins($config);
        $frameAncestors = $config->transport->embeddedFrameAncestors !== [] ? $config->transport->embeddedFrameAncestors : $allowedOrigins;
        $origin = $request->headers->get('Origin');
        $verifiedOrigin = $origin !== null && trim($origin) !== '' ? trim($origin) : null;

        if ($verifiedOrigin !== null && ! OriginMatcher::matches($origin, $allowedOrigins)) {
            return $this->applySecurityHeaders($this->originDenied(), $frameAncestors, null);
        }

        $response = strtoupper($request->getMethod()) === 'OPTIONS'
            ? new Response('', Response::HTTP_NO_CONTENT)
            : $this->customPage($type, $id, $request) ?? new Response(
                Json::encode([
                    'type' => $type,
                    'id' => $id,
                    'mode' => 'embedded',
                    'version' => $version->value,
                    'handshake' => [
                        'postMessage' => true,
                        'channel' => 'ucp.embedded',
                        'targetOrigin' => $verifiedOrigin ?? rtrim($config->protocol->baseUri, '/'),
                    ],
                    'links' => [
                        'self' => $this->uris->resolve($resolved->http),
                        'rest' => $this->restLink($config, $version, $type, $id),
                    ],
                ]),
                Response::HTTP_OK,
                ['Content-Type' => 'application/json'],
            );

        return $this->applySecurityHeaders($response, $frameAncestors, $verifiedOrigin);
    }

    private function originDenied(): Response
    {
        return new Response(
            Json::encode([
                'code' => 'origin_not_allowed',
                'content' => 'Origin is not allowlisted for embedded access.',
            ]),
            Response::HTTP_FORBIDDEN,
            ['Content-Type' => 'application/json'],
        );
    }

    private function customPage(string $type, string $id, Request $request): ?Response
    {
        foreach ($this->renderers as $renderer) {
            $custom = $renderer->render($type, $id, $request);

            if ($custom instanceof Response) {
                return $custom;
            }
        }

        return null;
    }

    private function restLink(RuntimeConfig $config, UcpProtocolVersion $version, string $type, string $id): string
    {
        $versionPrefix = $version === $config->protocol->primaryVersion ? '' : '/' . $version->value;
        $resource = $type === 'cart' ? 'carts' : 'checkout-sessions';

        return rtrim($config->protocol->baseUri, '/') . '/ucp' . $versionPrefix . '/v1/' . $resource . '/' . rawurlencode($id);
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
     * @param list<string> $frameAncestors
     */
    private function applySecurityHeaders(Response $response, array $frameAncestors, ?string $verifiedOrigin): Response
    {
        $this->applyPrivacyHeaders($response);
        $response->headers->remove('X-Frame-Options');
        $response->headers->set('Content-Security-Policy', OriginMatcher::frameAncestorsPolicy($frameAncestors));
        $response->headers->set('Vary', 'Origin');

        if ($verifiedOrigin !== null) {
            $response->headers->set('Access-Control-Allow-Origin', $verifiedOrigin);
            $response->headers->set('Access-Control-Allow-Methods', 'GET, OPTIONS');
            $response->headers->set('Access-Control-Allow-Headers', 'Content-Type, Authorization, UCP-Agent, Signature, Signature-Input, Content-Digest');
        }

        return $response;
    }

    /**
     * A refusal before a runtime configuration exists (transport off, version not served) knows no
     * frame ancestors, and the response is an error body with nothing to frame. It still carries the
     * policy the embedded protocol requires of every business response and never `X-Frame-Options`;
     * with no host origin to name, the only safe value is `'none'`.
     */
    private function applyRefusalHeaders(Response $response): Response
    {
        $this->applyPrivacyHeaders($response);
        $response->headers->remove('X-Frame-Options');
        $response->headers->set('Content-Security-Policy', "frame-ancestors 'none'");

        return $response;
    }

    /**
     * The same headers the permalink specification requires for a URL that identifies a buyer's
     * session, plus a robots directive so a leaked URL is not indexed.
     */
    private function applyPrivacyHeaders(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
