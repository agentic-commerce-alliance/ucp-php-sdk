<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Catalog;

use Ucp\Sdk\Domain\Common\Money;

/**
 * The cheapest and the dearest price among a product's variants, in one currency.
 *
 * It is always built from the variants, never typed in, so it cannot disagree with them:
 * `fromPrices()` takes the minimum and maximum of every price it is given.
 */
final class PriceRange
{
    public function __construct(
        public readonly Money $min,
        public readonly Money $max,
    ) {
        if ($min->currency !== $max->currency) {
            throw new \InvalidArgumentException('A price range is in one currency.');
        }

        if ($min->amount > $max->amount) {
            throw new \InvalidArgumentException('A price range minimum cannot exceed its maximum.');
        }
    }

    /**
     * @param non-empty-list<Money> $prices
     */
    public static function fromPrices(array $prices): self
    {
        $min = $max = $prices[0];

        foreach ($prices as $price) {
            if ($price->currency !== $min->currency) {
                throw new \InvalidArgumentException(sprintf('Cannot build a price range across %s and %s.', $min->currency, $price->currency));
            }

            if ($price->amount < $min->amount) {
                $min = $price;
            }

            if ($price->amount > $max->amount) {
                $max = $price;
            }
        }

        return new self($min, $max);
    }
}
