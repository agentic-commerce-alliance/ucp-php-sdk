<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Capability;

use Ucp\Sdk\Enum\OAuthClientAuthMethod;

/**
 * What a client presented to authenticate at the token endpoint, exactly one method per request
 * (RFC 6749 section 2.3). The bundle has already refused a method the authorization server metadata
 * does not advertise in `token_endpoint_auth_methods_supported`; checking the credential itself is
 * the host's, because the host registers the clients.
 *
 * - {@see OAuthClientAuthMethod::ClientSecretBasic} and {@see OAuthClientAuthMethod::ClientSecretPost}
 *   carry `$clientId` and `$clientSecret`.
 * - {@see OAuthClientAuthMethod::PrivateKeyJwt} carries `$clientAssertion`, a JWT the host verifies
 *   as RFC 7523 section 3 requires: signature with the client's registered key, `iss` and `sub` equal
 *   to the client id, `aud` naming this authorization server, `exp`, and `jti` not replayed.
 *   `$clientId` is the request's `client_id`, which RFC 7521 section 4.2 makes optional.
 * - {@see OAuthClientAuthMethod::None} carries only `$clientId`, of a client registered as public.
 */
final class OAuthClientCredentials
{
    public function __construct(
        public readonly OAuthClientAuthMethod $method,
        public readonly ?string $clientId,
        #[\SensitiveParameter]
        public readonly ?string $clientSecret = null,
        #[\SensitiveParameter]
        public readonly ?string $clientAssertion = null,
    ) {
    }
}
