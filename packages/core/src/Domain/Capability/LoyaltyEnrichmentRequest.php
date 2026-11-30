<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Capability;

/**
 * What the loyalty seam hands the provider: the operation being enriched, the buyer's
 * recognised eligibility claims (from `context.eligibility`) and the wire response the
 * membership will be attached to, so the provider can price an earning forecast from its totals.
 */
final readonly class LoyaltyEnrichmentRequest
{
    /**
     * @param list<string>            $claims   reverse-domain eligibility claims asserted by the buyer
     * @param array<array-key, mixed> $response the decoded wire response body
     */
    public function __construct(
        public string $operation,
        public array $claims,
        public array $response,
    ) {
    }
}
