<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Config;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Config\ProtocolConfig;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Internal\Config\ConfigAssert;

#[CoversClass(ProtocolConfig::class)]
#[CoversClass(ConfigAssert::class)]
final class ProtocolConfigTest extends TestCase
{
    #[Test]
    public function itServesOnlyThePrimaryVersionByDefault(): void
    {
        $config = new ProtocolConfig('https://shop.example');

        self::assertTrue($config->serves(UcpProtocolVersion::V20260825));
        self::assertFalse($config->serves(UcpProtocolVersion::V20260408));
    }

    #[Test]
    public function itServesBothVersionsSideBySideWhenEnabled(): void
    {
        $config = new ProtocolConfig(
            'https://shop.example',
            enabledVersions: [UcpProtocolVersion::V20260825, UcpProtocolVersion::V20260408],
        );

        self::assertTrue($config->serves(UcpProtocolVersion::V20260408));
        self::assertTrue($config->serves(UcpProtocolVersion::V20260825));
    }

    #[Test]
    public function itDropsDuplicateVersions(): void
    {
        $config = new ProtocolConfig(
            'https://shop.example',
            enabledVersions: [UcpProtocolVersion::V20260825, UcpProtocolVersion::V20260825, UcpProtocolVersion::V20260408],
        );

        self::assertSame([UcpProtocolVersion::V20260825, UcpProtocolVersion::V20260408], $config->enabledVersions);
    }

    #[Test]
    public function itRefusesEnabledVersionsWithoutThePrimaryOne(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('must contain the primary version 2026-08-25');

        new ProtocolConfig('https://shop.example', enabledVersions: [UcpProtocolVersion::V20260408]);
    }

    #[Test]
    public function itAcceptsABaseUriWithAPath(): void
    {
        self::assertSame('http://localhost:8080/ucp-base', (new ProtocolConfig('http://localhost:8080/ucp-base'))->baseUri);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidBaseUris(): iterable
    {
        yield 'empty' => [''];
        yield 'relative' => ['/shop'];
        yield 'host only' => ['shop.example'];
        yield 'unsupported scheme' => ['ftp://shop.example'];
        yield 'trailing slash' => ['https://shop.example/'];
        yield 'query' => ['https://shop.example?x=1'];
        yield 'fragment' => ['https://shop.example#top'];
        yield 'credentials' => ['https://user:secret@shop.example'];
        yield 'no host' => ['https://'];
    }

    #[Test]
    #[DataProvider('invalidBaseUris')]
    public function itRefusesAnInvalidBaseUri(string $baseUri): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new ProtocolConfig($baseUri);
    }

    #[Test]
    public function itRefusesABlankCapabilityId(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('ProtocolConfig::$enabledCapabilities must contain only non-empty strings.');

        new ProtocolConfig('https://shop.example', enabledCapabilities: ['dev.ucp.shopping.cart', ' ']);
    }

    #[Test]
    public function itKeepsExternalSupportedVersionsAdvertisedOnly(): void
    {
        $config = new ProtocolConfig(
            'https://shop.example',
            externalSupportedVersions: ['2026-04-08' => 'https://old.shop.example/.well-known/ucp'],
        );

        self::assertSame(['2026-04-08' => 'https://old.shop.example/.well-known/ucp'], $config->externalSupportedVersions);
        self::assertFalse($config->serves(UcpProtocolVersion::V20260408));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function nonDateVersionKeys(): iterable
    {
        yield 'underscores' => ['2026_04_08'];
        yield 'leading text' => ['v2026-04-08'];
        yield 'trailing text' => ['2026-04-08-beta'];
    }

    #[Test]
    #[DataProvider('nonDateVersionKeys')]
    public function itRefusesAnExternalVersionKeyThatIsNotADate(string $key): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(sprintf('ProtocolConfig::$externalSupportedVersions keys must be UCP version dates (YYYY-MM-DD), "%s" given.', $key));

        new ProtocolConfig('https://shop.example', externalSupportedVersions: [$key => 'https://old.shop.example']);
    }

    #[Test]
    public function itRefusesAnEmptyExternalProfileUri(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('ProtocolConfig::$externalSupportedVersions["2026-04-08"] must not be empty.');

        new ProtocolConfig('https://shop.example', externalSupportedVersions: ['2026-04-08' => '']);
    }
}
