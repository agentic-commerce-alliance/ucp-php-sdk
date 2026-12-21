<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Order;

use Ucp\Sdk\Domain\Common\Address;

/**
 * A buyer-facing delivery promise: which lines arrive together, how and where (`expectation.json`).
 */
final class OrderExpectation
{
    /**
     * @param list<OrderLineQuantity> $lineItems
     * @param string                  $methodType `shipping`, `pickup`, `digital`, or another value on 2026-08-25
     * @param Address                 $destination where the goods go; written as `postal_address.json`
     * @param ?string                 $description human-readable delivery promise, such as "Arrives in 5-8 business days"
     */
    public function __construct(
        public readonly string $id,
        public readonly array $lineItems,
        public readonly string $methodType,
        public readonly Address $destination,
        public readonly ?string $fulfillableOn = null,
        public readonly ?string $description = null,
    ) {
    }
}
