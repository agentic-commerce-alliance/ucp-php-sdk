<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Checkout;

use Ucp\Sdk\Domain\Common\Buyer;
use Ucp\Sdk\Domain\Common\LineItem;

/**
 * `create_checkout`. Either `lineItems` or `cartId` is present: with `cartId` the business takes the
 * cart's contents, context and buyer and ignores overlapping fields (cart-only creation).
 */
final readonly class CheckoutCreateCommand
{
    /**
     * @param list<LineItem>            $lineItems
     * @param array<string, mixed>|null $context
     * @param array<string, mixed>|null $signals
     * @param array<string, mixed>|null $attribution
     * @param array<string, mixed>      $extensions other capabilities' request members, by wire name
     */
    public function __construct(
        public array $lineItems = [],
        public ?string $cartId = null,
        public ?Buyer $buyer = null,
        public ?array $context = null,
        public ?array $signals = null,
        public ?array $attribution = null,
        public ?Payment $payment = null,
        public array $extensions = [],
    ) {
        if ($lineItems === [] && ($cartId === null || $cartId === '')) {
            throw new \InvalidArgumentException('Creating a checkout needs line_items or a cart_id.');
        }
    }
}
