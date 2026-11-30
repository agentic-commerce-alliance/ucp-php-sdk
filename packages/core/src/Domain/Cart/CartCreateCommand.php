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
final readonly class CartCreateCommand
{
    /**
     * @param list<LineItem> $lineItems
     * @param list<string>             $discountCodes
     */
    public function __construct(
        public array $lineItems,
        public ?Buyer $buyer = null,
        public ?Context $context = null,
        public ?Signals $signals = null,
        public ?Attribution $attribution = null,
        public array $discountCodes = [],
    ) {
        if ($lineItems === []) {
            throw new \InvalidArgumentException('A cart needs at least one line item.');
        }
    }
}
