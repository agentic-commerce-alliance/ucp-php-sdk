<?php

declare(strict_types=1);

namespace Ucp\Sdk\Enum;

/**
 * The host's answer to a token revocation request (RFC 7009), which the bundle turns into the
 * revocation response.
 */
enum OAuthRevocationOutcome
{
    /**
     * The token is invalid now: it was revoked, or it was already unknown, expired or revoked.
     * Answered with `200` (RFC 7009 section 2.2).
     */
    case Revoked;

    /**
     * The token was issued to a different client and stays valid. Answered with `400 invalid_grant`
     * (RFC 7009 section 2.1, RFC 6749 section 5.2).
     */
    case IssuedToAnotherClient;

    /**
     * The host cannot revoke a token of this type, for example a self-contained access token. Answered
     * with `400 unsupported_token_type` (RFC 7009 section 2.2.1).
     */
    case UnsupportedTokenType;
}
