<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Cart;

/**
 * The `discounts` object of a cart or a checkout (`shopping/discount.json`, `$defs/discounts_object`):
 * codes the platform submitted, and discounts the business applied. A request carries only
 * `$codes`; `$applied` is response-only.
 */
final class Discounts
{
    /**
     * @param list<string>          $codes
     * @param list<AppliedDiscount> $applied
     */
    public function __construct(
        public readonly array $codes = [],
        public readonly array $applied = [],
    ) {
    }
}
