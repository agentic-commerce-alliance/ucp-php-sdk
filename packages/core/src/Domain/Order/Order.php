<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Order;

use Ucp\Sdk\Domain\Common\JsonObject;
use Ucp\Sdk\Domain\Common\Total;

/**
 * The canonical, wire-free order a platform adapter hands to the SDK.
 *
 * A protocol pack's order codec turns it into the version's `shopping/order.json` document; the
 * `ucp` envelope is added by the kernel and never lives here.
 */
final readonly class Order
{
    /**
     * @param list<OrderLineItem>        $lineItems
     * @param list<Total>           $totals       must hold one `subtotal` and one `total`
     * @param list<OrderExpectation>     $expectations
     * @param list<OrderFulfillmentEvent> $events
     * @param list<OrderAdjustment>      $adjustments
     * @param list<JsonObject>           $policies     snapshot of the checkout policies (2026-08-25 only)
     * @param list<JsonObject>           $messages     business outcome messages
     */
    public function __construct(
        public string $id,
        public string $checkoutId,
        public string $permalinkUrl,
        public string $currency,
        public array $lineItems,
        public array $totals,
        public array $expectations = [],
        public array $events = [],
        public array $adjustments = [],
        public ?string $label = null,
        public array $policies = [],
        public array $messages = [],
        public ?JsonObject $attribution = null,
    ) {
        foreach (['id' => $id, 'checkout id' => $checkoutId, 'permalink url' => $permalinkUrl, 'currency' => $currency] as $name => $value) {
            if (trim($value) === '') {
                throw new \InvalidArgumentException(sprintf('An order needs a %s.', $name));
            }
        }
    }
}
