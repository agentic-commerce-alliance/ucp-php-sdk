<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Capability;

/**
 * The RFC 8414 authorization-server metadata document served at
 * `/.well-known/oauth-authorization-server`.
 *
 * Identity linking is a PKCE flow, so `code_challenge_methods_supported` is always exactly
 * `["S256"]` (RFC 7636 section 4.2 keeps `plain` for clients that cannot hash, which UCP does not
 * accept) and RFC 8414 would read an omitted value as "not supported". `iss` on the authorization
 * response (RFC 9207) is advertised by default so a client can detect mix-up attacks.
 *
 * `grant_types_supported` defaults to the authorization code grant alone. List `refresh_token` only
 * with an {@see \Ucp\Sdk\Provider\IdentityLinkingRefreshInterface}; the bundle's token endpoint
 * refuses a grant type the metadata does not list.
 *
 * UCP requires token revocation (RFC 7009), so set `revocation_endpoint`, normally the bundle's
 * `/ucp/v1/oauth/revoke`. The revocation endpoint accepts the client credentials the token endpoint
 * accepts, so `revocation_endpoint_auth_methods_supported` repeats
 * `token_endpoint_auth_methods_supported`; RFC 8414 would read an omitted value as
 * `client_secret_basic` alone.
 */
final class OAuthServerMetadata
{
    public const CODE_CHALLENGE_METHOD = 'S256';

    /**
     * @param list<string> $scopesSupported
     * @param list<string> $responseTypesSupported
     * @param list<string> $grantTypesSupported
     * @param list<string> $tokenEndpointAuthMethodsSupported
     */
    public function __construct(
        public readonly string $issuer,
        public readonly string $authorizationEndpoint,
        public readonly string $tokenEndpoint,
        public readonly array $scopesSupported = [],
        public readonly array $responseTypesSupported = ['code'],
        public readonly array $grantTypesSupported = ['authorization_code'],
        public readonly array $tokenEndpointAuthMethodsSupported = ['client_secret_post', 'private_key_jwt'],
        public readonly bool $authorizationResponseIssParameterSupported = true,
        public readonly ?string $revocationEndpoint = null,
    ) {
        if (preg_match('#^https://[^/?\#\s]+(?:/[^?\#\s]*)?$#', $issuer) !== 1) {
            throw new \InvalidArgumentException('The issuer must be an https URL without query or fragment (RFC 8414 section 2).');
        }

        foreach ([$authorizationEndpoint, $tokenEndpoint, $revocationEndpoint ?? $tokenEndpoint] as $endpoint) {
            if (preg_match('#^https://[^/\s]+#', $endpoint) !== 1) {
                throw new \InvalidArgumentException('OAuth endpoints must be https URLs.');
            }
        }

        if ($responseTypesSupported === []) {
            throw new \InvalidArgumentException('response_types_supported is required by RFC 8414.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function toWire(): array
    {
        $wire = [
            'issuer' => $this->issuer,
            'authorization_endpoint' => $this->authorizationEndpoint,
            'token_endpoint' => $this->tokenEndpoint,
            'response_types_supported' => $this->responseTypesSupported,
            'grant_types_supported' => $this->grantTypesSupported,
            'token_endpoint_auth_methods_supported' => $this->tokenEndpointAuthMethodsSupported,
            'code_challenge_methods_supported' => [self::CODE_CHALLENGE_METHOD],
            'authorization_response_iss_parameter_supported' => $this->authorizationResponseIssParameterSupported,
        ];

        if ($this->revocationEndpoint !== null) {
            $wire['revocation_endpoint'] = $this->revocationEndpoint;
            $wire['revocation_endpoint_auth_methods_supported'] = $this->tokenEndpointAuthMethodsSupported;
        }

        if ($this->scopesSupported !== []) {
            $wire['scopes_supported'] = $this->scopesSupported;
        }

        return $wire;
    }
}
