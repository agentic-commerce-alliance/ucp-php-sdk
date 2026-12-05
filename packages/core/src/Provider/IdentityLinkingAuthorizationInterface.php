<?php

declare(strict_types=1);

namespace Ucp\Sdk\Provider;

use Ucp\Sdk\Domain\Capability\OAuthAuthorizationDecision;
use Ucp\Sdk\Domain\Capability\OAuthAuthorizationRequest;
use Ucp\Sdk\Domain\Capability\OAuthClientCredentials;
use Ucp\Sdk\Domain\Capability\OAuthGrant;
use Ucp\Sdk\Domain\Capability\OAuthRevocationRequest;
use Ucp\Sdk\Domain\Capability\OAuthTokenResponse;
use Ucp\Sdk\Enum\OAuthRevocationOutcome;
use Ucp\Sdk\Kernel\RequestContext;

/**
 * The host side of the authorization server the Symfony bundle serves at `/ucp/v1/oauth/authorize`,
 * `/ucp/v1/oauth/token` and `/ucp/v1/oauth/revoke`. The bundle handles the protocol: PKCE `S256`, single-use hashed
 * authorization codes, binding a code to its client and `redirect_uri`, and parsing the client's
 * credentials. The host decides who the clients are and whether their credentials hold, who the buyer
 * is and what they consented to, and mints the tokens.
 *
 * Optional. Without an implementation the endpoints answer `404`, and a host that runs its own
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
     * Authenticates the client at the token endpoint, which UCP and RFC 6749 section 3.2.1 require
     * for every confidential client. Return the authenticated client id, or `null` to refuse the
     * request with `401 invalid_client`. The bundle passes only a method the authorization server
     * metadata advertises in `token_endpoint_auth_methods_supported`, and refuses the request if the
     * returned id differs from the request's `client_id`.
     */
    public function authenticateClient(OAuthClientCredentials $credentials, RequestContext $context): ?string;

    /**
     * Mints the tokens for a code the bundle has verified: it was issued to this client, the client
     * authenticated, the code was not used before and has not expired, it was presented with the same
     * `redirect_uri`, and its PKCE verifier matches.
     */
    public function issueTokens(OAuthGrant $grant, RequestContext $context): OAuthTokenResponse;

    /**
     * Revokes a token for the client the bundle has authenticated with the token endpoint's methods,
     * as UCP identity linking requires (RFC 7009).
     *
     * Return {@see OAuthRevocationOutcome::Revoked} for a token that is unknown, expired or already
     * revoked too, and {@see OAuthRevocationOutcome::IssuedToAnotherClient} without revoking anything
     * for another client's token. Revoking a refresh token MUST immediately invalidate every access
     * token issued from it; revoking an access token MAY revoke its refresh token as well.
     */
    public function revokeToken(OAuthRevocationRequest $request, RequestContext $context): OAuthRevocationOutcome;
}
