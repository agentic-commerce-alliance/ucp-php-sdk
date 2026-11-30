<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Security;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Security\JcsCanonicalizer;

/**
 * Expected values are the RFC 8785 text: Appendix B's number table and the section 3.2.2 and
 * 3.2.3 examples.
 */
final class JcsCanonicalizerRfc8785Test extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function appendixBNumbers(): iterable
    {
        yield 'zero' => ['0000000000000000', '0'];
        yield 'minus zero' => ['8000000000000000', '0'];
        yield 'min positive' => ['0000000000000001', '5e-324'];
        yield 'min negative' => ['8000000000000001', '-5e-324'];
        yield 'max positive' => ['7fefffffffffffff', '1.7976931348623157e+308'];
        yield 'max negative' => ['ffefffffffffffff', '-1.7976931348623157e+308'];
        yield 'max positive integer' => ['4340000000000000', '9007199254740992'];
        yield 'max negative integer' => ['c340000000000000', '-9007199254740992'];
        yield 'about 2**68' => ['4430000000000000', '295147905179352830000'];
        yield 'below 1e23' => ['44b52d02c7e14af5', '9.999999999999997e+22'];
        yield '1e23' => ['44b52d02c7e14af6', '1e+23'];
        yield 'above 1e23' => ['44b52d02c7e14af7', '1.0000000000000001e+23'];
        yield 'below 1e21 by two' => ['444b1ae4d6e2ef4e', '999999999999999700000'];
        yield 'below 1e21' => ['444b1ae4d6e2ef4f', '999999999999999900000'];
        yield '1e21' => ['444b1ae4d6e2ef50', '1e+21'];
        yield 'below 1e-6' => ['3eb0c6f7a0b5ed8c', '9.999999999999997e-7'];
        yield '1e-6' => ['3eb0c6f7a0b5ed8d', '0.000001'];
        yield '333333333.3333332' => ['41b3de4355555553', '333333333.3333332'];
        yield '333333333.33333325' => ['41b3de4355555554', '333333333.33333325'];
        yield '333333333.3333333' => ['41b3de4355555555', '333333333.3333333'];
        yield '333333333.3333334' => ['41b3de4355555556', '333333333.3333334'];
        yield '333333333.33333343' => ['41b3de4355555557', '333333333.33333343'];
        yield 'small negative' => ['becbf647612f3696', '-0.0000033333333333333333'];
        yield 'round to even' => ['43143ff3c1cb0959', '1424953923781206.2'];
    }

    #[DataProvider('appendixBNumbers')]
    public function testAppendixBNumberSerialization(string $ieee754, string $expected): void
    {
        $unpacked = unpack('E', (string) hex2bin($ieee754));
        self::assertIsArray($unpacked);

        self::assertSame($expected, (new JcsCanonicalizer())->canonicalize($unpacked[1]));
    }

    public function testNanAndInfinityAreRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new JcsCanonicalizer())->canonicalize(NAN);
    }

    public function testInfinityIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new JcsCanonicalizer())->canonicalize(INF);
    }

    public function testSection322SampleIsCanonicalized(): void
    {
        $json = <<<'JSON'
            {
              "numbers": [333333333.33333329, 1E30, 4.50,
                          2e-3, 0.000000000000000000000000001],
              "string": "\u20ac$\u000F\u000aA'\u0042\u0022\u005c\\\"\/",
              "literals": [null, true, false]
            }
            JSON;

        self::assertSame(
            <<<'CANONICAL'
                {"literals":[null,true,false],"numbers":[333333333.3333333,1e+30,4.5,0.002,1e-27],"string":"€$\u000f\nA'B\"\\\\\"/"}
                CANONICAL,
            (new JcsCanonicalizer())->canonicalizeJson($json),
        );
    }

    public function testSection323PropertiesAreSortedByUtf16CodeUnits(): void
    {
        $json = '{"€": "Euro Sign", "\r": "Carriage Return", "דּ": "Hebrew Letter Dalet With Dagesh",'
            . ' "1": "One", "😀": "Emoji: Grinning Face", "\u0080": "Control",'
            . ' "ö": "Latin Small Letter O With Diaeresis"}';

        $canonical = (new JcsCanonicalizer())->canonicalizeJson($json);

        self::assertSame(
            "{\"\\r\":\"Carriage Return\",\"1\":\"One\",\"\u{80}\":\"Control\",\"\u{f6}\":\"Latin Small Letter O With Diaeresis\",\"\u{20ac}\":\"Euro Sign\",\"\u{1F600}\":\"Emoji: Grinning Face\",\"\u{fb33}\":\"Hebrew Letter Dalet With Dagesh\"}",
            $canonical,
        );
    }

    public function testNestedObjectsInArraysAreSortedAndArrayOrderIsKept(): void
    {
        self::assertSame(
            '{"a":[{"x":1,"y":2},3,[{"b":1,"c":2}]],"b":true}',
            (new JcsCanonicalizer())->canonicalizeJson('{"b":true,"a":[{"y":2,"x":1},3,[{"c":2,"b":1}]]}'),
        );
    }

    public function testIntegersBeyondTheExactRangeAreFormattedAsDoubles(): void
    {
        self::assertSame('9007199254740992', (new JcsCanonicalizer())->canonicalize(9007199254740992));
        self::assertSame('9007199254740992', (new JcsCanonicalizer())->canonicalize(9007199254740993));
    }

    public function testLoneSurrogateIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new JcsCanonicalizer())->canonicalize("\xED\xA0\x80");
    }

    public function testKeyThatIsAPrefixOfAnotherSortsFirst(): void
    {
        self::assertSame('{"a":2,"ab":1,"abc":3}', (new JcsCanonicalizer())->canonicalizeJson('{"abc":3,"ab":1,"a":2}'));
    }

    public function testInvalidUtf8InAnObjectKeyIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('JCS requires valid UTF-8.');

        (new JcsCanonicalizer())->canonicalize(["\xff" => 1, 'b' => 2]);
    }

    public function testControlCharactersUseLowercaseUnicodeEscapes(): void
    {
        self::assertSame('"\u0000\u001f\b\t\n\f\r"', (new JcsCanonicalizer())->canonicalize("\x00\x1f\x08\x09\x0a\x0c\x0d"));
    }

    public function testInvalidJsonThrows(): void
    {
        $this->expectException(\JsonException::class);

        (new JcsCanonicalizer())->canonicalizeJson('{"a":');
    }

    public function testUnsupportedValueTypeThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new JcsCanonicalizer())->canonicalize(new \DateTimeImmutable());
    }
}
