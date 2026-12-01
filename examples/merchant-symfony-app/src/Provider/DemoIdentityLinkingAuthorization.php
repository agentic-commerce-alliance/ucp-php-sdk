<?php

declare(strict_types=1);

namespace Ucp\Example\Merchant\Provider;

use Ucp\Sdk\Domain\Capability\OAuthAuthorizationDecision;
use Ucp\Sdk\Domain\Capability\OAuthAuthorizationRequest;
use Ucp\Sdk\Domain\Capability\OAuthGrant;
use Ucp\Sdk\Domain\Capability\OAuthTokenResponse;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Provider\IdentityLinkingAuthorizationInterface;

/**
 * Demo authorization for the reference merchant. A platform identifies itself by an `https`
 * `client_id` URL (its profile URL) and may only redirect back to its own origin. The merchant has no
 * buyer accounts, so every request is granted for one demo buyer without a login or consent page; a
 * real shop returns {@see OAuthAuthorizationDecision::interactionRequired()} until the buyer has
 * signed in and agreed.
 */
final readonly class DemoIdentityLinkingAuthorization implements IdentityLinkingAuthorizationInterface
{
    private const DEMO_BUYER = 'demo-buyer';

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

    public function issueTokens(OAuthGrant $grant, RequestContext $context): OAuthTokenResponse
    {
        return new OAuthTokenResponse(rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '='), 3600, scope: $grant->scope);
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
