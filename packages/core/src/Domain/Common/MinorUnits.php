<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Common;

/**
 * Converts decimal amounts in a currency's major unit (12.34 EUR) to the integer minor units
 * (1234) that `Money` and `Total` carry.
 *
 * The number of minor-unit decimals is the ISO 4217 exponent of the currency, not a platform's
 * display rounding. Currencies that ISO 4217 lists with a minor unit other than two decimals are
 * tabled below; unknown codes and entries whose minor unit is "N.A." (XAU, XDR) use two, which is
 * this SDK's default rather than a value ISO 4217 defines.
 *
 * Table source: SIX Group, the ISO 4217 maintenance agency, "List One" published 2024-01-01
 * (https://www.six-group.com/en/products-services/financial-information/data-standards.html),
 * carried over from the SDK 0.0.x `MonetaryAmount` table.
 */
final class MinorUnits
{
    private const ZERO_DECIMAL = ['BIF', 'CLP', 'DJF', 'GNF', 'ISK', 'JPY', 'KMF', 'KRW', 'PYG', 'RWF', 'UGX', 'UYI', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'];
    private const THREE_DECIMAL = ['BHD', 'IQD', 'JOD', 'KWD', 'LYD', 'OMR', 'TND'];
    private const FOUR_DECIMAL = ['CLF', 'UYW'];

    /**
     * Number of minor-unit decimals of the currency; the code is matched case-insensitively.
     */
    public static function exponent(string $currency): int
    {
        $currency = strtoupper($currency);

        return match (true) {
            \in_array($currency, self::ZERO_DECIMAL, true) => 0,
            \in_array($currency, self::THREE_DECIMAL, true) => 3,
            \in_array($currency, self::FOUR_DECIMAL, true) => 4,
            default => 2,
        };
    }

    /**
     * Signed minor units of a major-unit amount, rounded half away from zero (-1.005 EUR is -101
     * cents). Use it for `Total::$amount`, where discounts are negative; `Money::fromMajorUnits()`
     * is the non-negative variant.
     *
     * The scaled value is first rounded to six decimals so that binary float noise does not decide
     * a half: 1.005 * 100 is 100.49999999999999 as a float, and still becomes 101.
     *
     * @throws \InvalidArgumentException when the amount is not finite or does not fit an integer
     */
    public static function fromMajorUnits(float $amount, string $currency): int
    {
        $scaled = round($amount * 10 ** self::exponent($currency), 6);

        if (!is_finite($scaled) || abs($scaled) >= 9.2e18) {
            throw new \InvalidArgumentException('The amount is not a finite number of minor units that fits an integer.');
        }

        return (int) round($scaled);
    }
}
