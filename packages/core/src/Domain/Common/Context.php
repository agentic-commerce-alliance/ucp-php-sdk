<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Common;

/**
 * What the platform knows about where and how the buyer is shopping, so a business can localise
 * catalog and cart results. All hints; none is binding.
 *
 * `$location` exists on 2026-08-25 only; the 2026-04-08 codec drops it.
 */
final class Context
{
    /**
     * @param list<string>         $eligibility reverse-DNS eligibility claims (`com.example.member`)
     * @param list<PaymentContext> $payment
     * @param array<string, mixed> $extensions
     */
    public function __construct(
        public readonly ?string $addressCountry = null,
        public readonly ?string $addressRegion = null,
        public readonly ?string $postalCode = null,
        public readonly ?string $location = null,
        public readonly ?string $intent = null,
        public readonly ?string $language = null,
        public readonly ?string $currency = null,
        public readonly array $eligibility = [],
        public readonly array $payment = [],
        public readonly array $extensions = [],
    ) {
    }
}
