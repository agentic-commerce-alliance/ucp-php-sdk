<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Cart;

/**
 * A discount the business applied. `$amount` is the total value in positive minor units.
 * `$method` is `each` or `across` and `$priority` orders stacking (1 is first).
 */
final class AppliedDiscount
{
    /**
     * @param list<DiscountAllocation> $allocations
     */
    public function __construct(
        public readonly string $title,
        public readonly int $amount,
        public readonly ?string $code = null,
        public readonly bool $automatic = false,
        public readonly ?string $method = null,
        public readonly ?int $priority = null,
        public readonly bool $provisional = false,
        public readonly ?string $eligibility = null,
        public readonly array $allocations = [],
    ) {
        if ($method !== null && ! in_array($method, ['each', 'across'], true)) {
            throw new \InvalidArgumentException('A discount method is "each" or "across".');
        }

        if ($priority !== null && $priority < 1) {
            throw new \InvalidArgumentException('A discount priority is at least 1.');
        }
    }
}
