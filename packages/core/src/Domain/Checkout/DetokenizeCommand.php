<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Checkout;

/**
 * `detokenize`: redeem a token for its credential. The binding must match the one it was issued for.
 */
final readonly class DetokenizeCommand
{
    public function __construct(
        public string $token,
        public TokenBinding $binding,
        public ?string $accessToken = null,
    ) {
    }
}
