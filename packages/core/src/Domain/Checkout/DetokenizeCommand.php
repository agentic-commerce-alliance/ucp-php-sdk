<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Checkout;

/**
 * `detokenize`: redeem a token for its credential. The binding must match the one it was issued for.
 */
final class DetokenizeCommand
{
    public function __construct(
        public readonly string $token,
        public readonly TokenBinding $binding,
        public readonly ?string $accessToken = null,
    ) {
    }
}
