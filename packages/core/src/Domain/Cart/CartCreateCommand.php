<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Cart;

use Ucp\Sdk\Domain\Common\Attribution;
use Ucp\Sdk\Domain\Common\Buyer;
use Ucp\Sdk\Domain\Common\Context;
use Ucp\Sdk\Domain\Common\LineItem;
use Ucp\Sdk\Domain\Common\Signals;

/**
 * `create_cart`: line items plus the optional buyer, context, signals, attribution and discount
 * codes a platform may send.
 */
final class CartCreateCommand
{
    /**
     * @param list<LineItem> $lineItems
     * @param list<string>|null $discountCodes `discounts.codes` as sent. `null` when the request
     *                                         carried none, which keeps the codes already on the
     *                                         cart; an empty list clears them.
     */
    public function __construct(
        public readonly array $lineItems,
        public readonly ?Buyer $buyer = null,
        public readonly ?Context $context = null,
        public readonly ?Signals $signals = null,
        public readonly ?Attribution $attribution = null,
        public readonly ?array $discountCodes = null,
    ) {
        if ($lineItems === []) {
            throw new \InvalidArgumentException('A cart needs at least one line item.');
        }
    }
}
