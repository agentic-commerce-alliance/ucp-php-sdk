<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Checkout;

/**
 * `tokenize`: exchange a credential for a token bound to a resource. The credential is sensitive
 * and must not be logged or stored by the SDK.
 */
final class TokenizeCommand
{
    /**
     * @param array<string, mixed> $credential `payment_credential.json`: `type` plus type-specific members
     * @param string|null          $accessToken the identity (`payment_identity.json`) the token is issued for
     */
    public function __construct(
        public readonly array $credential,
        public readonly TokenBinding $binding,
        public readonly ?string $accessToken = null,
    ) {
    }
}
