<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Support;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Tests\Support\PinnedSchema;

/**
 * Golden-fixture tests trust this helper to reject what the published schemas reject, so it is
 * checked against the pinned tree itself: a minimal valid cart passes, and a type error that is
 * only visible through a cross-file `$ref` (`types/total.json`) is still reported.
 */
final class PinnedSchemaTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function versions(): iterable
    {
        yield '2026-08-25' => ['2026-08-25'];
        yield '2026-04-08' => ['2026-04-08'];
    }

    #[DataProvider('versions')]
    public function testAMinimalCartIsValid(string $version): void
    {
        self::assertSame([], PinnedSchema::violations($version, 'shopping/cart.json', $this->cart($version, '100')));
    }

    #[DataProvider('versions')]
    public function testAViolationBehindACrossFileRefIsReported(string $version): void
    {
        self::assertSame(
            ['/totals/0/amount: The data (string) must match the type: integer'],
            PinnedSchema::violations($version, 'shopping/cart.json', $this->cart($version, '"100"')),
        );
    }

    public function testAnUnknownVersionIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        PinnedSchema::violations('2020-01-01', 'shopping/cart.json', '{}');
    }

    private function cart(string $version, string $subtotal): string
    {
        return '{"ucp":{"version":"' . $version . '"},"id":"c1","line_items":[],"currency":"EUR",'
            . '"totals":[{"type":"subtotal","amount":' . $subtotal . '},{"type":"total","amount":100}]}';
    }
}
