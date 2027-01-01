<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Capability;

/**
 * One `item_id_token:quantity` pair of a permalink's compact item path, with the identifier
 * already decoded.
 */
final class PermalinkItem
{
    public function __construct(
        public readonly string $id,
        public readonly int $quantity,
    ) {
        if ($id === '') {
            throw new \InvalidArgumentException('A permalink item needs an id.');
        }

        if ($quantity < 1) {
            throw new \InvalidArgumentException('A permalink item quantity must be a positive integer.');
        }
    }
}
