<?php

declare(strict_types=1);

namespace Ucp\Sdk\Provider;

use Ucp\Sdk\Domain\Capability\OAuthServerMetadata;
use Ucp\Sdk\Domain\Capability\ProtectedResourceMetadata;
use Ucp\Sdk\Kernel\RequestContext;

/**
 * The platform side of `dev.ucp.common.identity_linking`: what the Business's OAuth 2.0
 * authorization server publishes and which scopes gate which operations. The authorize and token
 * endpoints themselves are transport concerns of the Symfony bundle.
 */
interface IdentityLinkingProviderInterface
{
    public function authorizationServerMetadata(RequestContext $context): OAuthServerMetadata;

    public function protectedResourceMetadata(RequestContext $context): ProtectedResourceMetadata;

    /**
     * User-authenticated scopes, keyed by `{capability}:{scope}` (for example
     * `dev.ucp.shopping.order:read`). The value is the scope policy; an empty array means user
     * authentication is required with no further policy.
     *
     * @return array<string, array<string, mixed>>
     */
    public function scopes(RequestContext $context): array;

    /**
     * Trusted external identity providers, keyed by reverse-domain identifier, each an array of
     * `provider` entries (`{"type": "oauth2", "auth_url": ...}`). Empty means direct OAuth only.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public function providers(RequestContext $context): array;
}
