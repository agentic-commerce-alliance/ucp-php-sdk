<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Capability;

/**
 * Preview of the rewards the current transaction earns if it completes.
 */
final class EarningForecast
{
    /**
     * @param list<EarningBreakdown> $breakdown
     */
    public function __construct(
        public readonly int $amount,
        public readonly array $breakdown = [],
    ) {
        if ($amount < 0) {
            throw new \InvalidArgumentException('A reward amount cannot be negative.');
        }
    }
}
