<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Order;

use Ucp\Sdk\Domain\Common\JsonObject;

/**
 * A buyer-facing delivery promise: which lines arrive together, how and where (`expectation.json`).
 */
final readonly class OrderExpectation
{
    /**
     * @param list<OrderLineQuantity> $lineItems
     * @param string                  $methodType `shipping`, `pickup`, `digital`, or another value on 2026-08-25
     * @param JsonObject              $destination a postal address as the wire carries it
     */
    public function __construct(
        public string $id,
        public array $lineItems,
        public string $methodType,
        public JsonObject $destination,
        public ?string $fulfillableOn = null,
    ) {
    }
}
