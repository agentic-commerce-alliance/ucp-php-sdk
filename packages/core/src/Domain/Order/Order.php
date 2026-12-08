<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Order;

use Ucp\Sdk\Domain\Common\JsonObject;
use Ucp\Sdk\Domain\Common\Message;
use Ucp\Sdk\Domain\Common\Total;

/**
 * The canonical, wire-free order a platform adapter hands to the SDK.
 *
 * A protocol pack's order codec turns it into the version's `shopping/order.json` document; the
 * `ucp` envelope is added by the kernel and never lives here.
 */
final class Order
{
    /**
     * @param list<OrderLineItem>        $lineItems
     * @param list<Total>           $totals       must hold one `subtotal` and one `total`
     * @param list<OrderExpectation>     $expectations
     * @param list<OrderFulfillmentEvent> $events
     * @param list<OrderAdjustment>      $adjustments
     * @param list<JsonObject>           $policies     snapshot of the checkout policies (2026-08-25 only)
     * @param list<Message>              $messages     business outcome messages
     */
    public function __construct(
        public readonly string $id,
        public readonly string $checkoutId,
        public readonly string $permalinkUrl,
        public readonly string $currency,
        public readonly array $lineItems,
        public readonly array $totals,
        public readonly array $expectations = [],
        public readonly array $events = [],
        public readonly array $adjustments = [],
        public readonly ?string $label = null,
        public readonly array $policies = [],
        public readonly array $messages = [],
        public readonly ?JsonObject $attribution = null,
    ) {
        foreach (['id' => $id, 'checkout id' => $checkoutId, 'permalink url' => $permalinkUrl, 'currency' => $currency] as $name => $value) {
            if (trim($value) === '') {
                throw new \InvalidArgumentException(sprintf('An order needs a %s.', $name));
            }
        }
    }
}
