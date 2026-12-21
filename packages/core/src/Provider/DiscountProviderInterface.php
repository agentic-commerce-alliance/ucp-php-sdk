<?php

declare(strict_types=1);

namespace Ucp\Sdk\Provider;

use Ucp\Sdk\Domain\Cart\Cart;
use Ucp\Sdk\Domain\Cart\Discounts;
use Ucp\Sdk\Kernel\RequestContext;

/**
 * Resolves the discount codes a platform submitted into the discounts applied to a cart. The
 * discount capability adds a field to the cart; it has no operation of its own, so this runs
 * inside `create_cart` and `update_cart` when the capability is negotiated and the request carried
 * `discounts.codes`. An empty list is the buyer clearing the codes; a request without `codes` keeps
 * the cart's codes and does not reach this provider.
 *
 * It is not called when the cart provider returned a cart that already carries discounts. A
 * platform whose codes change the cart totals applies them in its cart provider and reports them
 * there; it needs no discount provider and registers `Ucp\Sdk\Module\DiscountModule` to
 * advertise the capability instead.
 */
interface DiscountProviderInterface
{
    /**
     * @param list<string> $codes
     */
    public function apply(Cart $cart, array $codes, RequestContext $context): Discounts;
}
