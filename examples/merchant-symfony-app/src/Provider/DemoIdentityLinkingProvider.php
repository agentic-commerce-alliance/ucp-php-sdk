<?php

declare(strict_types=1);

namespace Ucp\Example\Merchant\Provider;

use Ucp\Sdk\Domain\Capability\OAuthServerMetadata;
use Ucp\Sdk\Domain\Capability\ProtectedResourceMetadata;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Provider\IdentityLinkingProviderInterface;

final class DemoIdentityLinkingProvider implements IdentityLinkingProviderInterface
{
    public function authorizationServerMetadata(RequestContext $context): OAuthServerMetadata
    {
        $base = rtrim($context->config->protocol->baseUri, '/');
        $issuer = rtrim($context->config->oauth->issuer ?? $base, '/');

        return new OAuthServerMetadata(
            $issuer,
            $base . '/ucp/v1/oauth/authorize',
            $base . '/ucp/v1/oauth/token',
            ['dev.ucp.shopping.order:read', 'dev.ucp.shopping.checkout:write'],
            tokenEndpointAuthMethodsSupported: ['none'],
            revocationEndpoint: $base . '/ucp/v1/oauth/revoke',
        );
    }

    public function protectedResourceMetadata(RequestContext $context): ProtectedResourceMetadata
    {
        $base = rtrim($context->config->protocol->baseUri, '/');
        $issuer = rtrim($context->config->oauth->issuer ?? $base, '/');

        return new ProtectedResourceMetadata(
            $base . '/ucp/v1',
            [$issuer],
            ['dev.ucp.shopping.order:read', 'dev.ucp.shopping.checkout:write'],
        );
    }

    public function scopes(RequestContext $context): array
    {
        return [
            'dev.ucp.shopping.order:read' => [],
        ];
    }

    public function providers(RequestContext $context): array
    {
        return [];
    }
}
