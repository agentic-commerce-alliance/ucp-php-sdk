<?php

declare(strict_types=1);

namespace Ucp\Sdk\Provider;

use Ucp\Sdk\Domain\Capability\BuyerIdentity;
use Ucp\Sdk\Kernel\RequestContext;

/**
 * Verifies the user identity token a platform presents as `Authorization: Bearer`.
 *
 * The kernel asks on every request that carries a bearer token, and refuses an operation gated by a
 * scope in `config.scopes` with `401 identity_required` while no implementation exists, because UCP
 * requires a business to validate the token on every user-authenticated request.
 */
interface IdentityLinkingTokenVerifierInterface
{
    /**
     * The buyer the token stands for, or `null` to refuse it with `401 identity_required` and
     * `error="invalid_token"`.
     *
     * Check what RFC 9068 section 4 lists and UCP requires: the signature or the stored token, `iss`,
     * `aud` (this business's resource identifier), `exp`, and that the token was issued to the
     * platform making the request (`client_id` or `azp`). Report only the scopes whose per-scope
     * policy (`min_acr`, `max_token_age`, ...) the token satisfies; the kernel answers a missing one
     * with `403 insufficient_scope`.
     */
    public function verifyAccessToken(#[\SensitiveParameter] string $accessToken, RequestContext $context): ?BuyerIdentity;
}
