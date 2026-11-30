<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Checkout;

/**
 * Presentational data of a payment instrument (`display`): never a credential. The card members are
 * those of `card_payment_instrument.json`; other instrument types add theirs through `$extra`.
 */
final readonly class PaymentInstrumentDisplay
{
    /**
     * @param array<string, mixed> $extra members of non-card instrument types
     */
    public function __construct(
        public ?string $brand = null,
        public ?string $lastDigits = null,
        public ?int $expiryMonth = null,
        public ?int $expiryYear = null,
        public ?string $cardArt = null,
        public array $extra = [],
    ) {
    }

    public function isEmpty(): bool
    {
        return $this->brand === null && $this->lastDigits === null && $this->expiryMonth === null
            && $this->expiryYear === null && $this->cardArt === null && $this->extra === [];
    }
}
