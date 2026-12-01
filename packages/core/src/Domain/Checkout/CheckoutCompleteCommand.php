<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Checkout;

use Ucp\Sdk\Domain\Common\Buyer;

/**
 * `complete_checkout`. `payment` is required; `ap2` carries the checkout mandate when AP2 was
 * negotiated. A `cart_id` sent here is ignored by the codec, as the spec requires.
 */
final class CheckoutCompleteCommand
{
    /**
     * @param array<string, mixed>|null $signals
     * @param array<string, mixed>|null $attribution
     * @param array<string, mixed>      $extensions
     */
    public function __construct(
        public readonly string $id,
        public readonly Payment $payment,
        public readonly ?Ap2Data $ap2 = null,
        public readonly ?Buyer $buyer = null,
        public readonly ?array $signals = null,
        public readonly ?array $attribution = null,
        public readonly array $extensions = [],
    ) {
    }

    /**
     * The same command addressed to the session in the request path.
     */
    public function withId(string $id): self
    {
        return new self($id, $this->payment, $this->ap2, $this->buyer, $this->signals, $this->attribution, $this->extensions);
    }
}
