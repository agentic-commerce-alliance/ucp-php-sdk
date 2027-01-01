<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Checkout;

use Ucp\Sdk\Domain\Common\Address;

/**
 * A payment instrument of `payment.instruments` (`common/types/payment_instrument.json`).
 *
 * `$credential` is opaque on purpose: a token, a card or, under AP2, the `payment_mandate` at
 * `credential.token`. The SDK hands it to the payment handler untouched and never logs it.
 */
final class PaymentInstrument
{
    /**
     * @param array<string, mixed>|null $credential the credential object as sent (`type` is always present)
     * @param int|null                  $amount     minor units this instrument covers; only with split payments. On a
     *                                              request `null` leaves the contribution to the business
     *                                              (open amount); on a response it is the amount actually
     *                                              authorized or charged
     * @param array<string, mixed>      $extra      type-specific members (`additionalProperties: true`)
     */
    public function __construct(
        public readonly string $id,
        public readonly string $handlerId,
        public readonly string $type,
        public readonly ?array $credential = null,
        public readonly ?PaymentInstrumentDisplay $display = null,
        public readonly ?Address $billingAddress = null,
        public readonly ?bool $selected = null,
        public readonly ?int $amount = null,
        public readonly ?string $network = null,
        public readonly array $extra = [],
    ) {
        if ($id === '' || $handlerId === '' || $type === '') {
            throw new \InvalidArgumentException('A payment instrument needs an id, a handler id and a type.');
        }
    }
}
