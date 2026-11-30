<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Cart;

use Ucp\Sdk\Domain\Common\Attribution;
use Ucp\Sdk\Domain\Common\Buyer;
use Ucp\Sdk\Domain\Common\Context;
use Ucp\Sdk\Domain\Common\LineItem;
use Ucp\Sdk\Domain\Common\Signals;

/**
 * `update_cart`: replaces the cart's line items and optional fields. `$id` comes from the path
 * on 2026-08-25 and from the path or the body on 2026-04-08; the codec resolves it before the
 * command reaches a provider, so it is always set here.
 */
final readonly class CartUpdateCommand
{
    /**
     * @param list<LineItem> $lineItems
     * @param list<string>             $discountCodes
     */
    public function __construct(
        public string $id,
        public array $lineItems,
        public ?Buyer $buyer = null,
        public ?Context $context = null,
        public ?Signals $signals = null,
        public ?Attribution $attribution = null,
        public array $discountCodes = [],
    ) {
        if (trim($id) === '') {
            throw new \InvalidArgumentException('A cart update needs the cart id.');
        }

        if ($lineItems === []) {
            throw new \InvalidArgumentException('A cart needs at least one line item.');
        }
    }
}
