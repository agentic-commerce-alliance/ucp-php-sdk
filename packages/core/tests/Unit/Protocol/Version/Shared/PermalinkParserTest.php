<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Protocol\Version\Shared;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Domain\Capability\PermalinkIntent;
use Ucp\Sdk\Domain\Capability\PermalinkItem;
use Ucp\Sdk\Domain\Capability\PermalinkRedirect;
use Ucp\Sdk\Protocol\Version\Shared\PermalinkMalformedException;
use Ucp\Sdk\Protocol\Version\Shared\PermalinkParser;

#[CoversClass(PermalinkParser::class)]
#[CoversClass(PermalinkIntent::class)]
#[CoversClass(PermalinkItem::class)]
#[CoversClass(PermalinkRedirect::class)]
#[CoversClass(PermalinkMalformedException::class)]
final class PermalinkParserTest extends TestCase
{
    private PermalinkParser $parser;

    protected function setUp(): void
    {
        $this->parser = new PermalinkParser();
    }

    #[Test]
    public function itParsesCompactItemsFieldsAndAContinuationPath(): void
    {
        $intent = $this->parser->parse('sku-1:2,sku_2.b:1', 'buyer.email=a%40b.example&continue_to=%2Fcheckout%3Fa%3D1');

        self::assertSame(['sku-1', 'sku_2.b'], array_map(static fn (PermalinkItem $item): string => $item->id, $intent->items));
        self::assertSame([2, 1], array_map(static fn (PermalinkItem $item): int => $item->quantity, $intent->items));
        self::assertSame(['buyer.email' => 'a@b.example'], $intent->fields);
        self::assertSame('/checkout?a=1', $intent->continueTo);
    }

    #[Test]
    public function itDecodesATildeTokenAsBase64urlOfUtf8(): void
    {
        $token = '~' . rtrim(strtr(base64_encode('gid://shop/Variant/1:x'), '+/', '-_'), '=');

        $intent = $this->parser->parse($token . ':3', '');

        self::assertSame('gid://shop/Variant/1:x', $intent->items[0]->id);
    }

    #[Test]
    public function itTreatsAnEmptyPathAsTheNoItemRoute(): void
    {
        $intent = $this->parser->parse('', '');

        self::assertSame([], $intent->items);
        self::assertSame([], $intent->fields);
        self::assertNull($intent->continueTo);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function malformedPermalinks(): iterable
    {
        yield 'zero quantity' => ['sku:0', ''];
        yield 'missing quantity' => ['sku', ''];
        yield 'trailing comma' => ['sku:1,', ''];
        yield 'reserved character in token' => ['sk%u:1', ''];
        yield 'tilde token that is not base64url' => ['~!!:1', ''];
        yield 'tilde token that is not utf-8' => ['~' . rtrim(strtr(base64_encode("\xff\xfe"), '+/', '-_'), '=') . ':1', ''];
        yield 'empty field name' => ['', '=x'];
        yield 'repeated field' => ['', 'a=1&a=2'];
        yield 'absolute continue_to' => ['', 'continue_to=https%3A%2F%2Fevil.example'];
        yield 'protocol relative continue_to' => ['', 'continue_to=%2F%2Fevil.example'];
        yield 'backslash continue_to' => ['', 'continue_to=%2F%5Cevil.example'];
        yield 'control character continue_to' => ['', 'continue_to=%2Fa%0Ab'];
        yield 'double encoded protocol relative continue_to' => ['', 'continue_to=%2F%252F%252Fevil.example'];
        yield 'double encoded backslash continue_to' => ['', 'continue_to=%2Fa%255Cb'];
        yield 'relative continue_to' => ['', 'continue_to=checkout'];
    }

    #[Test]
    #[DataProvider('malformedPermalinks')]
    public function itRejectsAMalformedPermalink(string $path, string $query): void
    {
        $this->expectException(PermalinkMalformedException::class);

        $this->parser->parse($path, $query);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function dotSegmentDestinations(): iterable
    {
        yield 'parent segment' => ['/a/../b', '/b'];
        yield 'current segment' => ['/a/./b', '/a/b'];
        yield 'climbing above the root stays at the root' => ['/../../b', '/b'];
        yield 'trailing slash kept' => ['/a/b/', '/a/b/'];
        yield 'bare root' => ['/', '/'];
        yield 'query survives' => ['/a/../b?x=../c', '/b?x=../c'];
        yield 'duplicate slashes collapse' => ['/a//b', '/a/b'];
    }

    #[Test]
    #[DataProvider('dotSegmentDestinations')]
    public function itRemovesDotSegmentsFromTheContinuationPath(string $given, string $expected): void
    {
        $intent = $this->parser->parse('', 'continue_to=' . rawurlencode($given));

        self::assertSame($expected, $intent->continueTo);
    }

    #[Test]
    public function itBuildsASeeOtherRedirectThatIsNeitherCachedNorLeaksTheReferrer(): void
    {
        $redirect = new PermalinkRedirect('https://shop.example/checkout/1');

        self::assertSame(303, PermalinkRedirect::STATUS);
        self::assertSame(
            ['Location' => 'https://shop.example/checkout/1', 'Cache-Control' => 'no-store', 'Referrer-Policy' => 'no-referrer'],
            $redirect->headers(),
        );
    }
}
