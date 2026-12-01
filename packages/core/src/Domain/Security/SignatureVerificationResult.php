<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Security;

use Ucp\Sdk\Enum\SignatureAlgorithm;

/**
 * The outcome of verifying a request signature.
 */
final class SignatureVerificationResult
{
    public function __construct(
        public readonly bool $verified,
        public readonly ?string $kid = null,
        public readonly ?SignatureAlgorithm $algorithm = null,
        public readonly ?string $label = null,
        public readonly ?string $tag = null,
        public readonly ?string $keyUri = null,
        public readonly ?int $created = null,
        public readonly ?int $expires = null,
        public readonly ?string $nonce = null,
        public readonly bool $contentDigestVerified = false,
        public readonly bool $replayChecked = false,
        public readonly ?string $failureCode = null,
        public readonly ?string $failureReason = null,
    ) {
    }
}
