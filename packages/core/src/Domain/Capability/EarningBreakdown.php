<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Capability;

/**
 * One rule that contributed to an earning forecast. `$amount` is in the minor unit of the
 * membership's reward currency.
 */
final readonly class EarningBreakdown
{
    public function __construct(
        public string $id,
        public int $amount,
        public string $description,
        public ?string $benefitId = null,
    ) {
        if (trim($id) === '' || trim($description) === '') {
            throw new \InvalidArgumentException('An earning breakdown needs an id and a description.');
        }

        if ($amount < 0) {
            throw new \InvalidArgumentException('A reward amount cannot be negative.');
        }
    }
}
