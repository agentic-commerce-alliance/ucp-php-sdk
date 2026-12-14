<?php

declare(strict_types=1);

namespace Ucp\Sdk\Provider;

use Ucp\Sdk\Domain\Capability\OAuthRefreshRequest;
use Ucp\Sdk\Domain\Capability\OAuthTokenResponse;
use Ucp\Sdk\Kernel\RequestContext;

/**
 * The refresh token grant at `/ucp/v1/oauth/token`, for a host that issues refresh tokens from
 * {@see IdentityLinkingAuthorizationInterface::issueTokens()}.
 *
 * Optional. Without an implementation `grant_type=refresh_token` is answered with
 * `unsupported_grant_type`. With one, the grant is accepted only while the authorization server
 * metadata lists `refresh_token` in `grant_types_supported`, which the SDK default does not.
 */
interface IdentityLinkingRefreshInterface
{
    /**
     * Redeems a refresh token for the client the bundle has authenticated, or returns `null` to
     * refuse with `invalid_grant`.
     *
     * Refuse a token that is unknown, expired or revoked, or that was issued to another client
     * (RFC 6749 section 6), and a `scope` that is not part of the scope originally granted. Rotate
     * the refresh token and, if a rotated-out one is presented again, revoke the whole family:
     * RFC 9700 section 2.2.2 requires rotation or sender-constrained tokens for public clients.
     */
    public function refreshTokens(OAuthRefreshRequest $request, RequestContext $context): ?OAuthTokenResponse;
}
