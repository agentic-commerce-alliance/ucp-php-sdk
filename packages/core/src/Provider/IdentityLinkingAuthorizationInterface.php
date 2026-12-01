<?php

declare(strict_types=1);

namespace Ucp\Sdk\Provider;

use Ucp\Sdk\Domain\Capability\OAuthAuthorizationDecision;
use Ucp\Sdk\Domain\Capability\OAuthAuthorizationRequest;
use Ucp\Sdk\Domain\Capability\OAuthGrant;
use Ucp\Sdk\Domain\Capability\OAuthTokenResponse;
use Ucp\Sdk\Kernel\RequestContext;

/**
 * The host side of the authorization server the Symfony bundle serves at `/ucp/v1/oauth/authorize`
 * and `/ucp/v1/oauth/token`. The bundle handles the protocol: PKCE `S256`, single-use hashed
 * authorization codes, and binding a code to its client and `redirect_uri`. The host decides who the
 * clients are, who the buyer is and what they consented to, and mints the tokens.
 *
 * Optional. Without an implementation both endpoints answer `404`, and a host that runs its own
 * authorization server points the metadata of its {@see IdentityLinkingProviderInterface} at it.
 */
interface IdentityLinkingAuthorizationInterface
{
    /**
     * Whether `$redirectUri` is registered for `$clientId`. Asked before anything is redirected: a
     * request that fails this check is refused with `400` and never sent to `$redirectUri`
     * (RFC 6749 section 4.1.2.1).
     */
    public function isRedirectUriAllowed(string $clientId, string $redirectUri, RequestContext $context): bool;

    /**
     * The buyer's answer to an authorization request whose client and `redirect_uri` passed
     * {@see isRedirectUriAllowed()}. Return {@see OAuthAuthorizationDecision::interactionRequired()}
     * to send the buyer to a login or consent page that comes back to the same authorize URL once
     * the buyer is known; the request carries the buyer's session as the host keeps it.
     */
    public function authorize(OAuthAuthorizationRequest $request, RequestContext $context): OAuthAuthorizationDecision;

    /**
     * Mints the tokens for a code the bundle has verified: it was issued to this client, not used
     * before, not expired, presented with the same `redirect_uri`, and its PKCE verifier matches.
     */
    public function issueTokens(OAuthGrant $grant, RequestContext $context): OAuthTokenResponse;
}
