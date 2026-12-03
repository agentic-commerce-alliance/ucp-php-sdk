<?php

declare(strict_types=1);

namespace Ucp\Example\Merchant\Provider;

use Ucp\Example\Merchant\State\MerchantStateStore;
use Ucp\Sdk\Domain\Capability\BuyerIdentity;
use Ucp\Sdk\Domain\Profile\PlatformProfile;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Provider\IdentityLinkingTokenVerifierInterface;

/**
 * Accepts the access tokens {@see DemoIdentityLinkingAuthorization} issued, until they expire or are
 * revoked, and only from the platform they were issued to: the demo's `client_id` is a URL on the
 * platform's origin, so it must share the origin of the request's `UCP-Agent` profile.
 *
 * A real shop verifies its own token format here (signature or lookup, `iss`, `aud`, `exp`) and maps
 * its clients to platform profiles explicitly.
 */
final class DemoIdentityLinkingTokenVerifier implements IdentityLinkingTokenVerifierInterface
{
    public function __construct(private readonly MerchantStateStore $state)
    {
    }

    public function verifyAccessToken(#[\SensitiveParameter] string $accessToken, RequestContext $context): ?BuyerIdentity
    {
        $hash = hash('sha256', $accessToken);
        $stored = $this->state->read(static fn (array $state): mixed => $state['access_tokens'][$hash] ?? null);

        if (! is_array($stored) || ! is_int($stored['expires_at'] ?? null) || $stored['expires_at'] <= time()) {
            return null;
        }

        $subject = $stored['subject'] ?? null;
        $clientId = $stored['client_id'] ?? null;
        $scopes = $stored['scopes'] ?? null;

        if (! is_string($subject) || ! is_string($clientId) || ! is_array($scopes) || ! self::sameOrigin($clientId, $context)) {
            return null;
        }

        return new BuyerIdentity($subject, $clientId, array_values(array_filter($scopes, 'is_string')));
    }

    private static function sameOrigin(string $clientId, RequestContext $context): bool
    {
        $profile = $context->attribute(RequestContext::ATTR_PLATFORM_PROFILE);

        return $profile instanceof PlatformProfile && self::origin($profile->uri) !== null && self::origin($profile->uri) === self::origin($clientId);
    }

    private static function origin(string $uri): ?string
    {
        $parts = parse_url($uri);

        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        return strtolower($parts['scheme']) . '://' . strtolower($parts['host']) . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }
}
