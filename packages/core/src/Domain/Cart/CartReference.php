<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Cart;

/**
 * Names a cart for `get_cart` and `cancel_cart`, which carry no body.
 */
final readonly class CartReference
{
    public function __construct(
        public string $id,
    ) {
        if (trim($id) === '') {
            throw new \InvalidArgumentException('A cart reference needs an id.');
        }
    }
}
