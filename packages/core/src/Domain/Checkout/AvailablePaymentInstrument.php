<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Checkout;

/**
 * An instrument type a payment handler makes available, with optional constraints
 * (`available_payment_instrument.json`: `shopping/types/` in 2026-04-08, `common/types/` in
 * 2026-08-25).
 *
 * `$constraints` is written as given. Its shape is version-specific: 2026-04-08 leaves it open
 * ("structure depends on instrument type and active capabilities"), 2026-08-25 requires a
 * `common/types/constraint_expression.json`. Empty means no constraints and is omitted, as both
 * versions require at least one member when it is present.
 */
final class AvailablePaymentInstrument
{
    /**
     * @param array<string, mixed> $constraints
     */
    public function __construct(
        public readonly string $type,
        public readonly array $constraints = [],
    ) {
        if (trim($type) === '') {
            throw new \InvalidArgumentException('An available payment instrument needs a type.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function toWire(): array
    {
        return $this->constraints === [] ? ['type' => $this->type] : ['type' => $this->type, 'constraints' => $this->constraints];
    }
}
