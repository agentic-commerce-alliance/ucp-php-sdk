<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Internal\Config;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Internal\Config\ConfigAssert;

#[CoversClass(ConfigAssert::class)]
final class ConfigAssertTest extends TestCase
{
    #[Test]
    #[DoesNotPerformAssertions]
    public function atLeastAcceptsTheMinimumItself(): void
    {
        ConfigAssert::atLeast(60, 60, 'ttl');
    }

    #[Test]
    public function atLeastRejectsOneBelowTheMinimum(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('ttl must be at least 60, 59 given.');

        ConfigAssert::atLeast(59, 60, 'ttl');
    }

    #[Test]
    public function positiveRejectsZero(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('retries must be at least 1, 0 given.');

        ConfigAssert::positive(0, 'retries');
    }

    #[Test]
    public function nonEmptyRejectsWhitespace(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('kid must not be empty.');

        ConfigAssert::nonEmpty('  ', 'kid');
    }

    #[Test]
    #[DoesNotPerformAssertions]
    public function listOfNonEmptyStringsAcceptsStrings(): void
    {
        ConfigAssert::listOfNonEmptyStrings(['a.example', 'b.example'], 'hosts');
    }

    /**
     * @param array<array-key, mixed> $values
     */
    #[Test]
    #[DataProvider('invalidLists')]
    public function listOfNonEmptyStringsRejectsOtherEntries(array $values): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('hosts must contain only non-empty strings.');

        ConfigAssert::listOfNonEmptyStrings($values, 'hosts');
    }

    /**
     * @return iterable<string, array{array<array-key, mixed>}>
     */
    public static function invalidLists(): iterable
    {
        yield 'blank string' => [['a.example', ' ']];
        yield 'non-string' => [['a.example', 42]];
    }

    #[Test]
    #[DoesNotPerformAssertions]
    public function baseUriAcceptsAnAbsoluteUrlWithAPath(): void
    {
        ConfigAssert::baseUri('https://shop.example/ucp', 'baseUri');
    }

    #[Test]
    #[DataProvider('invalidBaseUris')]
    public function baseUriRejectsUnusableUrls(string $value): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('baseUri must be an absolute http(s) URL without credentials, query or fragment');

        ConfigAssert::baseUri($value, 'baseUri');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidBaseUris(): iterable
    {
        yield 'unparseable' => ['http:///'];
        yield 'relative' => ['/ucp'];
        yield 'other scheme' => ['ftp://shop.example'];
        yield 'user' => ['https://user@shop.example'];
        yield 'password' => ['https://user:secret@shop.example'];
        yield 'query' => ['https://shop.example?a=1'];
        yield 'fragment' => ['https://shop.example#top'];
    }

    #[Test]
    public function baseUriRejectsATrailingSlash(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('baseUri must not end with a slash, "https://shop.example/" given.');

        ConfigAssert::baseUri('https://shop.example/', 'baseUri');
    }

    #[Test]
    #[DoesNotPerformAssertions]
    public function isoDurationAcceptsAnIsoDuration(): void
    {
        ConfigAssert::isoDuration('P30D', 'retireAfter');
    }

    #[Test]
    public function isoDurationRejectsFreeText(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('retireAfter must be an ISO 8601 duration such as "P30D", "30 days" given.');

        ConfigAssert::isoDuration('30 days', 'retireAfter');
    }
}
