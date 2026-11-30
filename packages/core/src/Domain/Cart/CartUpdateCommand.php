<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Cart;

use Ucp\Sdk\Domain\Common\Attribution;
use Ucp\Sdk\Domain\Common\Buyer;
use Ucp\Sdk\Domain\Common\Context;
use Ucp\Sdk\Domain\Common\LineItem;
use Ucp\Sdk\Domain\Common\Signals;

/**
 * `update_cart`: replaces the cart's line items and optional fields. The cart id is the path
 * parameter and reaches the provider as its own argument. `$bodyId` is the `id` a 2026-04-08
 * body repeats (2026-08-25 omits it); the module rejects a body id that disagrees with the path.
 */
final readonly class CartUpdateCommand
{
    /**
     * @param list<LineItem> $lineItems
     * @param list<string> $discountCodes
     */
    public function __construct(
        public ?string $bodyId,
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
