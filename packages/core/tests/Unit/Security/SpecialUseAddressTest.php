<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Security;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Security\SpecialUseAddress;

final class SpecialUseAddressTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function specialUse(): iterable
    {
        yield 'this network' => ['0.0.0.1'];
        yield 'private 10/8 start' => ['10.0.0.0'];
        yield 'private 10/8 end' => ['10.255.255.255'];
        yield 'cgnat start' => ['100.64.0.0'];
        yield 'cgnat end' => ['100.127.255.255'];
        yield 'loopback' => ['127.0.0.1'];
        yield 'loopback end' => ['127.255.255.255'];
        yield 'link-local metadata' => ['169.254.169.254'];
        yield 'private 172.16 start' => ['172.16.0.0'];
        yield 'private 172.16 end' => ['172.31.255.255'];
        yield 'ietf assignments' => ['192.0.0.8'];
        yield 'test-net-1' => ['192.0.2.1'];
        yield '6to4 relay' => ['192.88.99.1'];
        yield 'private 192.168' => ['192.168.1.1'];
        yield 'benchmark start' => ['198.18.0.0'];
        yield 'benchmark end' => ['198.19.255.255'];
        yield 'test-net-2' => ['198.51.100.7'];
        yield 'test-net-3' => ['203.0.113.7'];
        yield 'multicast' => ['224.0.0.1'];
        yield 'reserved' => ['240.0.0.1'];
        yield 'broadcast' => ['255.255.255.255'];
        yield 'v6 unspecified' => ['::'];
        yield 'v6 loopback' => ['::1'];
        yield 'v6 discard' => ['100::1'];
        yield 'v6 ietf assignments' => ['2001:1ff::1'];
        yield 'v6 teredo' => ['2001::1'];
        yield 'v6 documentation' => ['2001:db8::1'];
        yield 'v6 documentation 3fff' => ['3fff::1'];
        yield 'v6 srv6' => ['5f00::1'];
        yield 'v6 unique local fc' => ['fc00::1'];
        yield 'v6 unique local fd' => ['fdff::1'];
        yield 'v6 link-local' => ['fe80::1'];
        yield 'v6 link-local end' => ['febf::1'];
        yield 'v6 site-local' => ['fec0::1'];
        yield 'v6 multicast' => ['ff02::1'];
        yield 'v6 nat64 local-use' => ['64:ff9b:1::1'];
        yield 'v6 siit' => ['::ffff:0:0:1'];
        yield 'v4-mapped loopback' => ['::ffff:127.0.0.1'];
        yield 'v4-mapped private' => ['::ffff:10.0.0.1'];
        yield 'v4-compatible loopback' => ['::7f00:1'];
        yield 'nat64 wellknown loopback' => ['64:ff9b::7f00:1'];
        yield 'nat64 wellknown metadata' => ['64:ff9b::a9fe:a9fe'];
        yield '6to4 loopback' => ['2002:7f00:1::1'];
        yield '6to4 private' => ['2002:c0a8:101::1'];
    }

    #[DataProvider('specialUse')]
    public function testSpecialUseAddressIsRecognised(string $ip): void
    {
        self::assertTrue(SpecialUseAddress::isSpecialUse($ip), $ip);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function publicAddresses(): iterable
    {
        yield 'google dns' => ['8.8.8.8'];
        yield 'below 10/8' => ['9.255.255.255'];
        yield 'above 10/8' => ['11.0.0.0'];
        yield 'below cgnat' => ['100.63.255.255'];
        yield 'above cgnat' => ['100.128.0.0'];
        yield 'below link-local' => ['169.253.255.255'];
        yield 'above link-local' => ['169.255.0.0'];
        yield 'below 172.16' => ['172.15.255.255'];
        yield 'above 172.31' => ['172.32.0.0'];
        yield 'below benchmark' => ['198.17.255.255'];
        yield 'above benchmark' => ['198.20.0.0'];
        yield 'below multicast' => ['223.255.255.255'];
        yield 'below 192.168' => ['192.167.255.255'];
        yield 'above 192.168' => ['192.169.0.0'];
        yield 'cloudflare v6' => ['2606:4700:4700::1111'];
        yield 'google v6' => ['2001:4860:4860::8888'];
        yield 'above ietf assignments' => ['2001:200::1'];
        yield 'below link-local v6' => ['fe7f::1'];
        yield 'below unique local' => ['fbff::1'];
        yield 'above unique local' => ['fe00::1'];
        yield 'v4-mapped public' => ['::ffff:8.8.8.8'];
        yield 'nat64 wellknown public' => ['64:ff9b::808:808'];
        yield '6to4 public' => ['2002:808:808::1'];
    }

    #[DataProvider('publicAddresses')]
    public function testPublicAddressIsNotSpecialUse(string $ip): void
    {
        self::assertFalse(SpecialUseAddress::isSpecialUse($ip), $ip);
    }

    public function testGarbageIsTreatedAsSpecialUseSoItCanNeverBeFetched(): void
    {
        self::assertTrue(SpecialUseAddress::isSpecialUse('not-an-ip'));
    }
}
