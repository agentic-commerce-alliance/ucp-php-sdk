<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Security;

/**
 * The outcome of verifying an SD-JWT mandate or a detached merchant authorization.
 *
 * `$failureCode` is one of the AP2 error codes the UCP extension defines, for example
 * `mandate_invalid_signature` or `merchant_authorization_invalid`.
 */
final class MandateVerificationResult
{
    /**
     * @param array<string, mixed> $claims disclosed claims, empty when verification failed
     */
    public function __construct(
        public readonly bool $verified,
        public readonly array $claims = [],
        public readonly ?string $issuerKid = null,
        public readonly ?string $failureCode = null,
        public readonly ?string $failureReason = null,
    ) {
    }

    public static function failed(string $code, string $reason): self
    {
        return new self(false, [], null, $code, $reason);
    }
}
