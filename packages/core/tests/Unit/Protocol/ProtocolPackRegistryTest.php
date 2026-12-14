<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Protocol;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Config\ProtocolConfig;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Protocol\ProtocolPackInterface;
use Ucp\Sdk\Protocol\ProtocolPackRegistry;
use Ucp\Sdk\Protocol\ProtocolSpecMetadata;
use Ucp\Sdk\Protocol\SchemaReference;

#[CoversClass(ProtocolPackRegistry::class)]
#[CoversClass(SchemaReference::class)]
#[CoversClass(ProtocolSpecMetadata::class)]
final class ProtocolPackRegistryTest extends TestCase
{
    #[Test]
    public function itReturnsThePackRegisteredForAVersion(): void
    {
        $pack = $this->pack(UcpProtocolVersion::V20260825);
        $registry = new ProtocolPackRegistry([$pack]);

        self::assertTrue($registry->has(UcpProtocolVersion::V20260825));
        self::assertSame($pack, $registry->get(UcpProtocolVersion::V20260825));
        self::assertFalse($registry->has(UcpProtocolVersion::V20260408));
    }

    #[Test]
    public function itFailsLoudlyForAVersionWithoutAPack(): void
    {
        $this->expectException(\OutOfBoundsException::class);

        (new ProtocolPackRegistry([]))->get(UcpProtocolVersion::V20260408);
    }

    #[Test]
    public function itRejectsTwoPacksForTheSameVersion(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new ProtocolPackRegistry([$this->pack(UcpProtocolVersion::V20260825), $this->pack(UcpProtocolVersion::V20260825)]);
    }

    #[Test]
    public function itListsOnlyThePacksTheConfigurationServes(): void
    {
        $newest = $this->pack(UcpProtocolVersion::V20260825);
        $registry = new ProtocolPackRegistry([$newest, $this->pack(UcpProtocolVersion::V20260408)]);

        self::assertSame([$newest], $registry->servedBy(new ProtocolConfig('https://shop.example')));
        self::assertCount(2, $registry->all());
    }

    private function pack(UcpProtocolVersion $version): ProtocolPackInterface
    {
        $pack = $this->createMock(ProtocolPackInterface::class);
        $pack->method('version')->willReturn($version);

        return $pack;
    }
}
