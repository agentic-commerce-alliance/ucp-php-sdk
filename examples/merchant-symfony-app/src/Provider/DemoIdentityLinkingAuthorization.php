<?php

declare(strict_types=1);

namespace Ucp\Example\Merchant\Provider;

use Ucp\Example\Merchant\State\MerchantStateStore;
use Ucp\Sdk\Domain\Capability\OAuthAuthorizationDecision;
use Ucp\Sdk\Domain\Capability\OAuthAuthorizationRequest;
use Ucp\Sdk\Domain\Capability\OAuthClientCredentials;
use Ucp\Sdk\Domain\Capability\OAuthGrant;
use Ucp\Sdk\Domain\Capability\OAuthRevocationRequest;
use Ucp\Sdk\Domain\Capability\OAuthTokenResponse;
use Ucp\Sdk\Enum\OAuthClientAuthMethod;
use Ucp\Sdk\Enum\OAuthRevocationOutcome;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Provider\IdentityLinkingAuthorizationInterface;

/**
 * Demo authorization for the reference merchant. A platform identifies itself by an `https`
 * `client_id` URL (its profile URL) and may only redirect back to its own origin. The merchant has no
 * buyer accounts, so every request is granted for one demo buyer without a login or consent page; a
 * real shop returns {@see OAuthAuthorizationDecision::interactionRequired()} until the buyer has
 * signed in and agreed.
 *
 * Every platform is a public client: the demo registers no secrets or keys, so it advertises only
 * `none` (see {@see DemoIdentityLinkingProvider}) and relies on PKCE. A real shop registers its
 * platforms and should require `private_key_jwt`.
 *
 * Access tokens are random strings kept as SHA-256 hashes in the merchant state, so
 * {@see DemoIdentityLinkingTokenVerifier} can check them and revocation removes them. The demo issues
 * no refresh tokens.
 */
final class DemoIdentityLinkingAuthorization implements IdentityLinkingAuthorizationInterface
{
    private const DEMO_BUYER = 'demo-buyer';
    private const TOKEN_TTL_SECONDS = 3600;

    public function __construct(private readonly MerchantStateStore $state)
    {
    }

    public function isRedirectUriAllowed(string $clientId, string $redirectUri, RequestContext $context): bool
    {
        $client = self::origin($clientId);

        return $client !== null && str_starts_with($client, 'https://') && $client === self::origin($redirectUri)
            && ! str_contains($redirectUri, '#');
    }

    public function authorize(OAuthAuthorizationRequest $request, RequestContext $context): OAuthAuthorizationDecision
    {
        return OAuthAuthorizationDecision::granted(self::DEMO_BUYER);
    }

    public function authenticateClient(OAuthClientCredentials $credentials, RequestContext $context): ?string
    {
        $clientId = $credentials->clientId;

        return $credentials->method === OAuthClientAuthMethod::None && $clientId !== null && str_starts_with((string) self::origin($clientId), 'https://')
            ? $clientId
            : null;
    }

    public function issueTokens(OAuthGrant $grant, RequestContext $context): OAuthTokenResponse
    {
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $this->state->transaction(static function (array &$state) use ($token, $grant): void {
            $state['access_tokens'][hash('sha256', $token)] = [
                'subject' => $grant->subject,
                'client_id' => $grant->clientId,
                'scopes' => $grant->scope === '' ? [] : explode(' ', $grant->scope),
                'expires_at' => time() + self::TOKEN_TTL_SECONDS,
            ];
        });

        return new OAuthTokenResponse($token, self::TOKEN_TTL_SECONDS, scope: $grant->scope);
    }

    /**
     * Removes an access token of the requesting client. An unknown token is already invalid. A shop that
     * issues refresh tokens also invalidates the access tokens issued from a revoked one.
     */
    public function revokeToken(OAuthRevocationRequest $request, RequestContext $context): OAuthRevocationOutcome
    {
        $hash = hash('sha256', $request->token);

        return $this->state->transaction(static function (array &$state) use ($hash, $request): OAuthRevocationOutcome {
            $stored = $state['access_tokens'][$hash] ?? null;

            if (is_array($stored) && ($stored['client_id'] ?? null) !== $request->clientId) {
                return OAuthRevocationOutcome::IssuedToAnotherClient;
            }

            unset($state['access_tokens'][$hash]);

            return OAuthRevocationOutcome::Revoked;
        });
    }

    private static function origin(string $uri): ?string
    {
        $parts = parse_url($uri);

        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host']) || isset($parts['user'])) {
            return null;
        }

        return strtolower($parts['scheme']) . '://' . strtolower($parts['host']) . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }
}
