<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Security;

/**
 * The outcome of verifying an SD-JWT mandate or a detached merchant authorization.
 *
 * `$failureCode` is one of the AP2 error codes the UCP extension defines, for example
 * `mandate_invalid_signature` or `merchant_authorization_invalid`.
 */
final readonly class MandateVerificationResult
{
    /**
     * @param array<string, mixed> $claims disclosed claims, empty when verification failed
     */
    public function __construct(
        public bool $verified,
        public array $claims = [],
        public ?string $issuerKid = null,
        public ?string $failureCode = null,
        public ?string $failureReason = null,
    ) {
    }

    public static function failed(string $code, string $reason): self
    {
        return new self(false, [], null, $code, $reason);
    }
}
