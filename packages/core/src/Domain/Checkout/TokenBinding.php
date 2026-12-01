<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Checkout;

/**
 * The resource a token is bound to. 2026-08-25 names it `{type, id}`; 2026-04-08 only ever binds to
 * a checkout (`{checkout_id}`), which the codec maps to type `dev.ucp.shopping.checkout`.
 */
final class TokenBinding
{
    public const CHECKOUT = 'dev.ucp.shopping.checkout';

    public function __construct(
        public readonly string $type,
        public readonly string $id,
    ) {
        if (trim($type) === '' || trim($id) === '') {
            throw new \InvalidArgumentException('A token binding needs a type and an id.');
        }
    }

    public function isCheckout(): bool
    {
        return $this->type === self::CHECKOUT;
    }
}
