<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Checkout;

/**
 * `common/types/instrument_group.json`: how many instruments of which types may share a payment.
 */
final readonly class InstrumentGroup
{
    /**
     * @param list<string> $types instrument types the group admits
     */
    public function __construct(
        public array $types,
        public ?int $min = null,
        public ?int $max = null,
    ) {
        if ($types === []) {
            throw new \InvalidArgumentException('An instrument group needs at least one type.');
        }
    }

    public function admits(string $type): bool
    {
        return in_array($type, $this->types, true);
    }
}
