<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Domain\Common;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Domain\Common\MinorUnits;
use Ucp\Sdk\Domain\Common\Money;

#[CoversClass(MinorUnits::class)]
#[CoversClass(Money::class)]
final class MinorUnitsTest extends TestCase
{
    /**
     * @return iterable<string, array{string, int}>
     */
    public static function exponents(): iterable
    {
        yield 'two decimals' => ['EUR', 2];
        yield 'zero decimals' => ['JPY', 0];
        yield 'first zero decimal code' => ['BIF', 0];
        yield 'last zero decimal code' => ['XPF', 0];
        yield 'three decimals' => ['KWD', 3];
        yield 'first three decimal code' => ['BHD', 3];
        yield 'last three decimal code' => ['TND', 3];
        yield 'four decimals' => ['CLF', 4];
        yield 'second four decimal code' => ['UYW', 4];
        yield 'unknown code falls back to two' => ['ZZZ', 2];
        yield 'no minor unit entry falls back to two' => ['XAU', 2];
        yield 'lower case code' => ['jpy', 0];
    }

    #[Test]
    #[DataProvider('exponents')]
    public function exponent_follows_iso_4217(string $currency, int $expected): void
    {
        self::assertSame($expected, MinorUnits::exponent($currency));
    }

    /**
     * @return iterable<string, array{float, string, int}>
     */
    public static function conversions(): iterable
    {
        yield 'euro cents' => [12.34, 'EUR', 1234];
        yield 'yen has no minor unit' => [1500.0, 'JPY', 1500];
        yield 'dinar has three decimals' => [1.234, 'KWD', 1234];
        yield 'unidad de fomento has four decimals' => [1.2345, 'CLF', 12345];
        yield 'unknown code uses two decimals' => [2.5, 'ZZZ', 250];
        yield 'lower case code' => [9.99, 'eur', 999];
        yield 'zero' => [0.0, 'EUR', 0];
        yield 'float noise does not decide a half' => [1.005, 'EUR', 101];
        yield 'another float noise case' => [8.285, 'EUR', 829];
        yield 'float noise in a three decimal currency' => [1.0005, 'KWD', 1001];
        yield 'half rounds up' => [0.125, 'EUR', 13];
        yield 'yen half rounds up' => [0.5, 'JPY', 1];
        yield 'sum of floats' => [0.1 + 0.2, 'EUR', 30];
        yield 'negative amount' => [-12.34, 'EUR', -1234];
        yield 'negative half rounds away from zero' => [-1.005, 'EUR', -101];
        yield 'negative yen' => [-250.0, 'JPY', -250];
        yield 'negative dinar' => [-0.5, 'KWD', -500];
    }

    #[Test]
    #[DataProvider('conversions')]
    public function converts_major_units_to_signed_minor_units(float $amount, string $currency, int $expected): void
    {
        self::assertSame($expected, MinorUnits::fromMajorUnits($amount, $currency));
    }

    #[Test]
    public function rejects_a_non_finite_amount(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        MinorUnits::fromMajorUnits(NAN, 'EUR');
    }

    #[Test]
    public function rejects_an_amount_beyond_the_integer_range(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        MinorUnits::fromMajorUnits(1.0e17, 'EUR');
    }

    #[Test]
    public function money_from_major_units_uses_the_currency_exponent(): void
    {
        $money = Money::fromMajorUnits(1.234, 'kwd');

        self::assertSame(1234, $money->amount);
        self::assertSame('KWD', $money->currency);
    }

    #[Test]
    public function money_from_major_units_rejects_a_negative_amount(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Money::fromMajorUnits(-0.01, 'EUR');
    }
}
