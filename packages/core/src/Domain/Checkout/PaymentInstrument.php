<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Checkout;

/**
 * A payment instrument of `payment.instruments` (`common/types/payment_instrument.json`).
 *
 * `$credential` is opaque on purpose: a token, a card or, under AP2, the `payment_mandate` at
 * `credential.token`. The SDK hands it to the payment handler untouched and never logs it.
 */
final readonly class PaymentInstrument
{
    /**
     * @param array<string, mixed>|null $credential the credential object as sent (`type` is always present)
     * @param int|null                  $amount     minor units this instrument covers; only with split payments
     * @param array<string, mixed>      $extra      type-specific members (`additionalProperties: true`)
     */
    public function __construct(
        public string $id,
        public string $handlerId,
        public string $type,
        public ?array $credential = null,
        public ?PaymentInstrumentDisplay $display = null,
        public ?PostalAddress $billingAddress = null,
        public ?bool $selected = null,
        public ?int $amount = null,
        public ?string $network = null,
        public array $extra = [],
    ) {
        if ($id === '' || $handlerId === '' || $type === '') {
            throw new \InvalidArgumentException('A payment instrument needs an id, a handler id and a type.');
        }
    }
}
