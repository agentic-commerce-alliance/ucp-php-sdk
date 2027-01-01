<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Config;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Config\IdempotencyConfig;
use Ucp\Sdk\Config\ProtocolConfig;
use Ucp\Sdk\Config\SecurityConfig;
use Ucp\Sdk\Config\TransportConfig;
use Ucp\Sdk\Enum\PlatformPolicy;
use Ucp\Sdk\Enum\SignaturePolicy;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpProtocolVersion;

/**
 * Every case starts from a group whose fields all differ from the defaults and from the replacement,
 * so a wither that drops, resets or swaps another field fails the comparison.
 */
#[CoversClass(SecurityConfig::class)]
#[CoversClass(TransportConfig::class)]
#[CoversClass(IdempotencyConfig::class)]
#[CoversClass(ProtocolConfig::class)]
final class ConfigGroupWithersTest extends TestCase
{
    /**
     * @return iterable<string, array{object, \Closure, object}>
     */
    public static function withers(): iterable
    {
        $security = new SecurityConfig(SignaturePolicy::Off, true, 120, PlatformPolicy::All, ['profiles.example'], ['agent.example'], 1024, true);

        yield 'signature policy' => [$security, static fn (SecurityConfig $c): object => $c->withSignaturePolicy(SignaturePolicy::Strict), new SecurityConfig(SignaturePolicy::Strict, true, 120, PlatformPolicy::All, ['profiles.example'], ['agent.example'], 1024, true)];
        yield 'response signing' => [$security, static fn (SecurityConfig $c): object => $c->withResponseSigningEnabled(false), new SecurityConfig(SignaturePolicy::Off, false, 120, PlatformPolicy::All, ['profiles.example'], ['agent.example'], 1024, true)];
        yield 'signature lifetime' => [$security, static fn (SecurityConfig $c): object => $c->withSignatureMaxLifetimeSeconds(60), new SecurityConfig(SignaturePolicy::Off, true, 60, PlatformPolicy::All, ['profiles.example'], ['agent.example'], 1024, true)];
        yield 'platform policy' => [$security, static fn (SecurityConfig $c): object => $c->withPlatformPolicy(PlatformPolicy::Listed), new SecurityConfig(SignaturePolicy::Off, true, 120, PlatformPolicy::Listed, ['profiles.example'], ['agent.example'], 1024, true)];
        yield 'allowed profile hosts' => [$security, static fn (SecurityConfig $c): object => $c->withAllowedProfileHosts(['shop.example']), new SecurityConfig(SignaturePolicy::Off, true, 120, PlatformPolicy::All, ['shop.example'], ['agent.example'], 1024, true)];
        yield 'allowed agent domains' => [$security, static fn (SecurityConfig $c): object => $c->withAllowedAgentDomains(['other-agent.example']), new SecurityConfig(SignaturePolicy::Off, true, 120, PlatformPolicy::All, ['profiles.example'], ['other-agent.example'], 1024, true)];
        yield 'request body limit' => [$security, static fn (SecurityConfig $c): object => $c->withMaxRequestBodyBytes(2048), new SecurityConfig(SignaturePolicy::Off, true, 120, PlatformPolicy::All, ['profiles.example'], ['agent.example'], 2048, true)];
        yield 'ap2' => [$security, static fn (SecurityConfig $c): object => $c->withAp2Enabled(false), new SecurityConfig(SignaturePolicy::Off, true, 120, PlatformPolicy::All, ['profiles.example'], ['agent.example'], 1024, false)];

        $protocol = new ProtocolConfig('https://shop.example', UcpProtocolVersion::V20260408, [UcpProtocolVersion::V20260408, UcpProtocolVersion::V20260825], ['dev.ucp.shopping.checkout'], ['2025-12-01' => 'https://elsewhere.example/.well-known/ucp/2025-12-01'], true);

        yield 'base uri' => [$protocol, static fn (ProtocolConfig $c): object => $c->withBaseUri('https://other.example'), new ProtocolConfig('https://other.example', UcpProtocolVersion::V20260408, [UcpProtocolVersion::V20260408, UcpProtocolVersion::V20260825], ['dev.ucp.shopping.checkout'], ['2025-12-01' => 'https://elsewhere.example/.well-known/ucp/2025-12-01'], true)];
        yield 'primary version' => [$protocol, static fn (ProtocolConfig $c): object => $c->withPrimaryVersion(UcpProtocolVersion::V20260825), new ProtocolConfig('https://shop.example', UcpProtocolVersion::V20260825, [UcpProtocolVersion::V20260408, UcpProtocolVersion::V20260825], ['dev.ucp.shopping.checkout'], ['2025-12-01' => 'https://elsewhere.example/.well-known/ucp/2025-12-01'], true)];
        yield 'primary version with its enabled versions' => [$protocol, static fn (ProtocolConfig $c): object => $c->withPrimaryVersion(UcpProtocolVersion::V20260825, [UcpProtocolVersion::V20260825]), new ProtocolConfig('https://shop.example', UcpProtocolVersion::V20260825, [UcpProtocolVersion::V20260825], ['dev.ucp.shopping.checkout'], ['2025-12-01' => 'https://elsewhere.example/.well-known/ucp/2025-12-01'], true)];
        yield 'enabled versions' => [$protocol, static fn (ProtocolConfig $c): object => $c->withEnabledVersions([UcpProtocolVersion::V20260408]), new ProtocolConfig('https://shop.example', UcpProtocolVersion::V20260408, [UcpProtocolVersion::V20260408], ['dev.ucp.shopping.checkout'], ['2025-12-01' => 'https://elsewhere.example/.well-known/ucp/2025-12-01'], true)];
        yield 'enabled capabilities' => [$protocol, static fn (ProtocolConfig $c): object => $c->withEnabledCapabilities(['dev.ucp.shopping.cart']), new ProtocolConfig('https://shop.example', UcpProtocolVersion::V20260408, [UcpProtocolVersion::V20260408, UcpProtocolVersion::V20260825], ['dev.ucp.shopping.cart'], ['2025-12-01' => 'https://elsewhere.example/.well-known/ucp/2025-12-01'], true)];
        yield 'external supported versions' => [$protocol, static fn (ProtocolConfig $c): object => $c->withExternalSupportedVersions([]), new ProtocolConfig('https://shop.example', UcpProtocolVersion::V20260408, [UcpProtocolVersion::V20260408, UcpProtocolVersion::V20260825], ['dev.ucp.shopping.checkout'], [], true)];
        yield 'fulfillment on catalog' => [$protocol, static fn (ProtocolConfig $c): object => $c->withFulfillmentOnCatalog(false), new ProtocolConfig('https://shop.example', UcpProtocolVersion::V20260408, [UcpProtocolVersion::V20260408, UcpProtocolVersion::V20260825], ['dev.ucp.shopping.checkout'], ['2025-12-01' => 'https://elsewhere.example/.well-known/ucp/2025-12-01'], false)];

        $transport = new TransportConfig([Transport::Rest, Transport::Mcp], ['mcp' => 'https://shop.example/mcp'], ['https://agent.example'], ['2026-04-08' => ['mcp' => 'https://shop.example/2026-04-08/mcp']], ['https://host.example'], ['window.open']);

        yield 'enabled transports' => [$transport, static fn (TransportConfig $c): object => $c->withEnabled([Transport::Rest, Transport::Mcp, Transport::A2a]), new TransportConfig([Transport::Rest, Transport::Mcp, Transport::A2a], ['mcp' => 'https://shop.example/mcp'], ['https://agent.example'], ['2026-04-08' => ['mcp' => 'https://shop.example/2026-04-08/mcp']], ['https://host.example'], ['window.open'])];
        yield 'enabled transports with their endpoints' => [$transport, static fn (TransportConfig $c): object => $c->withEnabled([Transport::Rest], []), new TransportConfig([Transport::Rest], [], ['https://agent.example'], ['2026-04-08' => ['mcp' => 'https://shop.example/2026-04-08/mcp']], ['https://host.example'], ['window.open'])];
        yield 'endpoints' => [$transport, static fn (TransportConfig $c): object => $c->withEndpoints(['mcp' => 'https://mcp.shop.example']), new TransportConfig([Transport::Rest, Transport::Mcp], ['mcp' => 'https://mcp.shop.example'], ['https://agent.example'], ['2026-04-08' => ['mcp' => 'https://shop.example/2026-04-08/mcp']], ['https://host.example'], ['window.open'])];
        yield 'allowed embedded origins' => [$transport, static fn (TransportConfig $c): object => $c->withAllowedEmbeddedOrigins(['https://other-agent.example']), new TransportConfig([Transport::Rest, Transport::Mcp], ['mcp' => 'https://shop.example/mcp'], ['https://other-agent.example'], ['2026-04-08' => ['mcp' => 'https://shop.example/2026-04-08/mcp']], ['https://host.example'], ['window.open'])];
        yield 'embedded frame ancestors' => [$transport, static fn (TransportConfig $c): object => $c->withEmbeddedFrameAncestors(['https://other-host.example']), new TransportConfig([Transport::Rest, Transport::Mcp], ['mcp' => 'https://shop.example/mcp'], ['https://agent.example'], ['2026-04-08' => ['mcp' => 'https://shop.example/2026-04-08/mcp']], ['https://other-host.example'], ['window.open'])];
        yield 'embedded delegations' => [$transport, static fn (TransportConfig $c): object => $c->withEmbeddedDelegations(['payment.credential']), new TransportConfig([Transport::Rest, Transport::Mcp], ['mcp' => 'https://shop.example/mcp'], ['https://agent.example'], ['2026-04-08' => ['mcp' => 'https://shop.example/2026-04-08/mcp']], ['https://host.example'], ['payment.credential'])];
        yield 'version endpoints' => [$transport, static fn (TransportConfig $c): object => $c->withVersionEndpoints([]), new TransportConfig([Transport::Rest, Transport::Mcp], ['mcp' => 'https://shop.example/mcp'], ['https://agent.example'], [], ['https://host.example'], ['window.open'])];

        $idempotency = new IdempotencyConfig(true, 60, 1024);

        yield 'idempotency required' => [$idempotency, static fn (IdempotencyConfig $c): object => $c->withRequired(false), new IdempotencyConfig(false, 60, 1024)];
        yield 'idempotency ttl' => [$idempotency, static fn (IdempotencyConfig $c): object => $c->withTtlSeconds(120), new IdempotencyConfig(true, 120, 1024)];
        yield 'stored response bytes' => [$idempotency, static fn (IdempotencyConfig $c): object => $c->withMaxStoredResponseBytes(2048), new IdempotencyConfig(true, 60, 2048)];
    }

    /**
     * @param \Closure $with
     */
    #[Test]
    #[DataProvider('withers')]
    public function aWitherReplacesOnlyItsOwnField(object $original, \Closure $with, object $expected): void
    {
        $before = clone $original;

        $changed = $with($original);

        self::assertEquals($expected, $changed);
        self::assertNotSame($original, $changed);
        self::assertEquals($before, $original);
    }

    #[Test]
    public function aWitherValidatesLikeTheConstructor(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('SecurityConfig::$maxRequestBodyBytes must be at least 1, 0 given.');

        (new SecurityConfig())->withMaxRequestBodyBytes(0);
    }

    #[Test]
    public function droppingTheMcpEndpointAloneIsRefusedWhileMcpIsEnabled(): void
    {
        $transport = new TransportConfig([Transport::Rest, Transport::Mcp], ['mcp' => 'https://shop.example/mcp']);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The MCP transport requires an explicit "mcp" endpoint.');

        $transport->withEndpoints([]);
    }

    #[Test]
    public function aResolverChangesOnlyTheFieldsItOwns(): void
    {
        $configured = new SecurityConfig(SignaturePolicy::Log, true, 120, PlatformPolicy::Listed, [], [], 1024, true);

        $resolved = $configured
            ->withSignaturePolicy(SignaturePolicy::Strict)
            ->withAllowedProfileHosts(['shop.example']);

        self::assertEquals(new SecurityConfig(SignaturePolicy::Strict, true, 120, PlatformPolicy::Listed, ['shop.example'], [], 1024, true), $resolved);
    }
}
