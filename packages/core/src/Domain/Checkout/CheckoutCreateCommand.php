<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Checkout;

use Ucp\Sdk\Domain\Common\Attribution;
use Ucp\Sdk\Domain\Common\Buyer;
use Ucp\Sdk\Domain\Common\Context;
use Ucp\Sdk\Domain\Common\LineItem;
use Ucp\Sdk\Domain\Common\Signals;

/**
 * `create_checkout`. Either `lineItems` or `cartId` is present: with `cartId` the business takes the
 * cart's contents, context and buyer and ignores overlapping fields (cart-only creation).
 */
final class CheckoutCreateCommand
{
    /**
     * @param list<LineItem>            $lineItems
     * @param array<string, mixed>      $extensions other capabilities' request members, by wire name
     * @param list<string>|null         $discountCodes `discounts.codes` as sent. `null` when the request
     *                                                carried none, which keeps the codes already on
     *                                                the session; an empty list clears them.
     */
    public function __construct(
        public readonly array $lineItems = [],
        public readonly ?string $cartId = null,
        public readonly ?Buyer $buyer = null,
        public readonly ?Context $context = null,
        public readonly ?Signals $signals = null,
        public readonly ?Attribution $attribution = null,
        public readonly ?Payment $payment = null,
        public readonly array $extensions = [],
        public readonly ?array $discountCodes = null,
    ) {
        if ($lineItems === [] && ($cartId === null || $cartId === '')) {
            throw new \InvalidArgumentException('Creating a checkout needs line_items or a cart_id.');
        }
    }
}
