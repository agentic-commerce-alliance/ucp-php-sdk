<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Checkout;

use Ucp\Sdk\Domain\Common\Attribution;
use Ucp\Sdk\Domain\Common\Buyer;
use Ucp\Sdk\Domain\Common\Signals;

/**
 * `complete_checkout`. `payment` is required; `ap2` carries the checkout mandate when AP2 was
 * negotiated. A `cart_id` sent here is ignored by the codec, as the spec requires.
 */
final class CheckoutCompleteCommand
{
    /**
     * @param array<string, mixed>      $extensions
     */
    public function __construct(
        public readonly string $id,
        public readonly Payment $payment,
        public readonly ?Ap2Data $ap2 = null,
        public readonly ?Buyer $buyer = null,
        public readonly ?Signals $signals = null,
        public readonly ?Attribution $attribution = null,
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
