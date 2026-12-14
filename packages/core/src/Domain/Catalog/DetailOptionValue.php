<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Catalog;

/**
 * An option value in a product detail response: whether the value exists on any variant and
 * whether a variant with it can be bought, given the buyer's current selection.
 */
final class DetailOptionValue
{
    public function __construct(
        public readonly OptionValue $value,
        public readonly ?bool $available = null,
        public readonly ?bool $exists = null,
    ) {
    }
}
