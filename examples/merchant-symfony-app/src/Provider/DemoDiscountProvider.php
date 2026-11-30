<?php

declare(strict_types=1);

namespace Ucp\Example\Merchant\Provider;

use Ucp\Sdk\Domain\Cart\AppliedDiscount;
use Ucp\Sdk\Domain\Cart\Cart;
use Ucp\Sdk\Domain\Cart\DiscountAllocation;
use Ucp\Sdk\Domain\Cart\Discounts;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Provider\DiscountProviderInterface;

/**
 * Deterministic discount codes for conformance testing:
 * - `SAVE10` -> 10% off subtotal
 * - `TEST1`  -> 500 minor units ($5.00) off subtotal
 * - `TEST2`  -> 15% off subtotal
 * Any unknown code is left out of `$applied` (the cart provider attaches a warning message).
 */
final readonly class DemoDiscountProvider implements DiscountProviderInterface
{
    public function apply(Cart $cart, array $codes, RequestContext $context): Discounts
    {
        $subtotal = 0;

        foreach ($cart->totals as $total) {
            if ($total->type === 'subtotal') {
                $subtotal = $total->amount;
                break;
            }
        }

        $applied = [];

        foreach ($codes as $rawCode) {
            $code = strtoupper(trim($rawCode));
            $discount = $this->resolveCode($code, $subtotal);

            if ($discount !== null) {
                $applied[] = $discount;
            }
        }

        return new Discounts($codes, $applied);
    }

    public function resolveCode(string $code, int $subtotal): ?AppliedDiscount
    {
        return match ($code) {
            'SAVE10' => new AppliedDiscount(
                '10% Off (SAVE10)',
                (int) round($subtotal * 0.10),
                code: 'SAVE10',
                method: 'across',
                priority: 1,
                allocations: [new DiscountAllocation('$.totals', (int) round($subtotal * 0.10))],
            ),
            'TEST1' => new AppliedDiscount(
                '$5 Off (TEST1)',
                min($subtotal, 500),
                code: 'TEST1',
                method: 'across',
                priority: 1,
                allocations: [new DiscountAllocation('$.totals', min($subtotal, 500))],
            ),
            'TEST2' => new AppliedDiscount(
                '15% Off (TEST2)',
                (int) round($subtotal * 0.15),
                code: 'TEST2',
                method: 'across',
                priority: 1,
                allocations: [new DiscountAllocation('$.totals', (int) round($subtotal * 0.15))],
            ),
            default => null,
        };
    }
}
