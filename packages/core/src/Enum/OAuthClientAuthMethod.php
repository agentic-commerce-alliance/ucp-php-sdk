<?php

declare(strict_types=1);

namespace Ucp\Sdk\Enum;

/**
 * How a client authenticated at the token endpoint, named as in the IANA "OAuth Token Endpoint
 * Authentication Methods" registry that `token_endpoint_auth_methods_supported` (RFC 8414) lists.
 */
enum OAuthClientAuthMethod: string
{
    /** `Authorization: Basic` with the client id and secret (RFC 6749 section 2.3.1). */
    case ClientSecretBasic = 'client_secret_basic';

    /** `client_id` and `client_secret` in the request body (RFC 6749 section 2.3.1). */
    case ClientSecretPost = 'client_secret_post';

    /** A JWT signed with the client's key in `client_assertion` (RFC 7523 section 2.2). */
    case PrivateKeyJwt = 'private_key_jwt';

    /** A public client that sends only `client_id` and relies on PKCE (RFC 8252). */
    case None = 'none';
}
