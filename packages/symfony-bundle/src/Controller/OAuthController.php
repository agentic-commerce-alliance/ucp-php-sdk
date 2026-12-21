<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Controller;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpCapability;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\RestErrorRenderer;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Internal\Json;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Module\IdentityLinkingModule;
use Ucp\Sdk\Protocol\ProtocolPackRegistry;
use Ucp\Sdk\Service\RuntimeConfigResolverInterface;
use Ucp\Sdk\Symfony\Bridge\OAuthAuthorizationFlow;
use Ucp\Sdk\Symfony\Bridge\SymfonyHttpBridge;

/**
 * Identity Linking: OAuth 2.0 authorization code flow with mandatory PKCE (`S256`).
 * - `GET /.well-known/oauth-protected-resource` (RFC 9728)
 * - `GET /.well-known/oauth-authorization-server` (RFC 8414)
 * - `GET|POST /ucp/v1/oauth/authorize`
 * - `POST /ucp/v1/oauth/token`
 * - `POST /ucp/v1/oauth/revoke` (RFC 7009)
 *
 * The metadata documents exist only while identity linking is served: an
 * {@see IdentityLinkingModule} is registered and `enabledCapabilities` does not exclude it. The
 * authorize, token and revocation endpoints additionally need the host's
 * `Ucp\Sdk\Provider\IdentityLinkingAuthorizationInterface`, which knows the clients and the buyer and
 * mints the tokens. Anything not served answers `404`.
 */
final class OAuthController
{
    public function __construct(
        private readonly RuntimeConfigResolverInterface $configs,
        private readonly ProtocolPackRegistry $packs,
        private readonly RestErrorRenderer $restErrors,
        private readonly SymfonyHttpBridge $bridge,
        private readonly ?IdentityLinkingModule $identityLinking = null,
        private readonly ?OAuthAuthorizationFlow $flow = null,
    ) {
    }

    public function protectedResourceMetadata(Request $request): Response
    {
        $context = $this->requestContext($request);

        if ($context instanceof Response) {
            return $context;
        }

        if ($this->identityLinking === null || ! $this->served($context)) {
            return $this->notFound();
        }

        return $this->metadata($this->identityLinking->protectedResourceMetadata($context));
    }

    public function authorizationServerMetadata(Request $request): Response
    {
        $context = $this->requestContext($request);

        if ($context instanceof Response) {
            return $context;
        }

        if ($this->identityLinking === null || ! $this->served($context)) {
            return $this->notFound();
        }

        return $this->metadata($this->identityLinking->authorizationServerMetadata($context));
    }

    public function authorize(Request $request): Response
    {
        $context = $this->requestContext($request);

        if ($context instanceof Response) {
            return $context;
        }

        return $this->flow !== null && $this->served($context) ? $this->flow->authorize($request, $context) : $this->notFound();
    }

    public function token(Request $request): Response
    {
        $context = $this->requestContext($request);

        if ($context instanceof Response) {
            return $context;
        }

        if ($this->flow === null || $this->identityLinking === null || ! $this->served($context)) {
            return $this->notFound();
        }

        return $this->flow->token($request, $context, $this->identityLinking->authorizationServer($context));
    }

    public function revoke(Request $request): Response
    {
        $context = $this->requestContext($request);

        if ($context instanceof Response) {
            return $context;
        }

        if ($this->flow === null || $this->identityLinking === null || ! $this->served($context)) {
            return $this->notFound();
        }

        return $this->flow->revoke($request, $context, $this->identityLinking->authorizationServer($context));
    }

    /**
     * The request's context, or the error response when the runtime configuration resolver refused it.
     */
    private function requestContext(Request $request): RequestContext|Response
    {
        $resolved = ResolvedRequest::resolve($request, null, null, $this->bridge, $this->configs);

        if (! $resolved instanceof ResolvedRequest) {
            return ResolvedRequest::error($this->restErrors, $resolved);
        }

        return new RequestContext(Transport::Rest, $resolved->http, $resolved->config, bin2hex(random_bytes(8)), $resolved->version, $this->packs->get($resolved->version));
    }

    private function served(RequestContext $context): bool
    {
        $enabled = $context->config->protocol->enabledCapabilities;

        return $this->identityLinking !== null && ($enabled === [] || in_array(UcpCapability::IdentityLinking->value, $enabled, true));
    }

    /**
     * @param array<string, mixed> $document
     */
    private function metadata(array $document): Response
    {
        return new Response(Json::encode($document), Response::HTTP_OK, [
            'Content-Type' => 'application/json',
            'Cache-Control' => 'public, max-age=300',
        ]);
    }

    private function notFound(): Response
    {
        return ResolvedRequest::error($this->restErrors, new UcpProtocolException(ProtocolErrorCode::EndpointNotFound));
    }
}
