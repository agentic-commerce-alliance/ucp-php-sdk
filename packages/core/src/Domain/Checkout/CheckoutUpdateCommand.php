<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Checkout;

use Ucp\Sdk\Domain\Common\Attribution;
use Ucp\Sdk\Domain\Common\Buyer;
use Ucp\Sdk\Domain\Common\Context;
use Ucp\Sdk\Domain\Common\LineItem;
use Ucp\Sdk\Domain\Common\Signals;

/**
 * `update_checkout`: a full replacement of the mutable parts of the session, as the spec's `PUT`
 * defines. `id` comes from the path on 2026-08-25 and from the body or path on 2026-04-08.
 */
final class CheckoutUpdateCommand
{
    /**
     * @param list<LineItem>            $lineItems
     * @param array<string, mixed>      $extensions
     * @param list<string>|null         $discountCodes `discounts.codes` as sent. `null` when the request
     *                                                carried none, which keeps the codes already on
     *                                                the session; an empty list clears them.
     */
    public function __construct(
        public readonly string $id,
        public readonly array $lineItems,
        public readonly ?Buyer $buyer = null,
        public readonly ?Context $context = null,
        public readonly ?Signals $signals = null,
        public readonly ?Attribution $attribution = null,
        public readonly ?Payment $payment = null,
        public readonly array $extensions = [],
        public readonly ?array $discountCodes = null,
    ) {
    }

    /**
     * The same command addressed to the session in the request path.
     */
    public function withId(string $id): self
    {
        return new self($id, $this->lineItems, $this->buyer, $this->context, $this->signals, $this->attribution, $this->payment, $this->extensions, $this->discountCodes);
    }
}
