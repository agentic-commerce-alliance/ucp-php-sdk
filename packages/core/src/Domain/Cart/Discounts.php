<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Cart;

/**
 * The `discounts` object of a cart: codes the platform submitted, and discounts the business
 * applied. A request carries only `$codes`; `$applied` is response-only.
 */
final readonly class Discounts
{
    /**
     * @param list<string>          $codes
     * @param list<AppliedDiscount> $applied
     */
    public function __construct(
        public array $codes = [],
        public array $applied = [],
    ) {
    }
}
