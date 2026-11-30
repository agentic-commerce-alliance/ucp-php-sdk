<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Common;

/**
 * What the platform knows about where and how the buyer is shopping, so a business can localise
 * catalog and cart results. All hints; none is binding.
 *
 * `$location` exists on 2026-08-25 only; the 2026-04-08 codec drops it.
 */
final readonly class Context
{
    /**
     * @param list<string>         $eligibility reverse-DNS eligibility claims (`com.example.member`)
     * @param list<PaymentContext> $payment
     * @param array<string, mixed> $extensions
     */
    public function __construct(
        public ?string $addressCountry = null,
        public ?string $addressRegion = null,
        public ?string $postalCode = null,
        public ?string $location = null,
        public ?string $intent = null,
        public ?string $language = null,
        public ?string $currency = null,
        public array $eligibility = [],
        public array $payment = [],
        public array $extensions = [],
    ) {
    }
}
