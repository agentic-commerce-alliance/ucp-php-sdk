<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Security;

use Ucp\Sdk\Enum\SignatureAlgorithm;

/**
 * The outcome of verifying a request signature.
 */
final readonly class SignatureVerificationResult
{
    public function __construct(
        public bool $verified,
        public ?string $kid = null,
        public ?SignatureAlgorithm $algorithm = null,
        public ?string $label = null,
        public ?string $tag = null,
        public ?string $keyUri = null,
        public ?int $created = null,
        public ?int $expires = null,
        public ?string $nonce = null,
        public bool $contentDigestVerified = false,
        public bool $replayChecked = false,
        public ?string $failureCode = null,
        public ?string $failureReason = null,
    ) {
    }
}
