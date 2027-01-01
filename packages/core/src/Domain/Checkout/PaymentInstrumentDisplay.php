<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Checkout;

/**
 * Presentational data of a payment instrument (`display`): never a credential. The card members are
 * those of `card_payment_instrument.json`; other instrument types add theirs through `$extra`.
 */
final class PaymentInstrumentDisplay
{
    /**
     * @param array<string, mixed> $extra members of non-card instrument types
     */
    public function __construct(
        public readonly ?string $brand = null,
        public readonly ?string $lastDigits = null,
        public readonly ?int $expiryMonth = null,
        public readonly ?int $expiryYear = null,
        public readonly ?string $cardArt = null,
        public readonly array $extra = [],
    ) {
    }

    public function isEmpty(): bool
    {
        return $this->brand === null && $this->lastDigits === null && $this->expiryMonth === null
            && $this->expiryYear === null && $this->cardArt === null && $this->extra === [];
    }
}
