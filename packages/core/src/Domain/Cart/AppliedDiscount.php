<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Cart;

/**
 * A discount the business applied. `$amount` is the total value in positive minor units.
 * `$method` is `each` or `across` and `$priority` orders stacking (1 is first).
 */
final readonly class AppliedDiscount
{
    /**
     * @param list<DiscountAllocation> $allocations
     */
    public function __construct(
        public string $title,
        public int $amount,
        public ?string $code = null,
        public bool $automatic = false,
        public ?string $method = null,
        public ?int $priority = null,
        public bool $provisional = false,
        public ?string $eligibility = null,
        public array $allocations = [],
    ) {
        if ($method !== null && ! in_array($method, ['each', 'across'], true)) {
            throw new \InvalidArgumentException('A discount method is "each" or "across".');
        }

        if ($priority !== null && $priority < 1) {
            throw new \InvalidArgumentException('A discount priority is at least 1.');
        }
    }
}
