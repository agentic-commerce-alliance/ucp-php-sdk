<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Checkout;

/**
 * `order` of a checkout once an order exists (`shopping/types/order_confirmation.json`, identical in
 * both pinned versions).
 */
final class OrderConfirmation
{
    /**
     * @param string      $id           the order id
     * @param string      $permalinkUrl where the buyer can view the order
     * @param string|null $label        human-readable order label, such as an order number
     */
    public function __construct(
        public readonly string $id,
        public readonly string $permalinkUrl,
        public readonly ?string $label = null,
    ) {
        if (trim($id) === '' || trim($permalinkUrl) === '') {
            throw new \InvalidArgumentException('An order confirmation needs an id and a permalink_url.');
        }
    }
}
