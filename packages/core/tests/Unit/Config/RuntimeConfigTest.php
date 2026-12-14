<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Config;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Config\DiscoveryConfig;
use Ucp\Sdk\Config\ProtocolConfig;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Config\SecurityConfig;
use Ucp\Sdk\Config\TransportConfig;
use Ucp\Sdk\Enum\PlatformPolicy;
use Ucp\Sdk\Enum\SignatureAlgorithm;
use Ucp\Sdk\Enum\SignaturePolicy;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpProtocolVersion;

#[CoversClass(RuntimeConfig::class)]
#[CoversClass(\Ucp\Sdk\Config\RuntimeConfigBuilder::class)]
final class RuntimeConfigTest extends TestCase
{
    #[Test]
    public function itBuildsSafeDefaultsFromABaseUriAlone(): void
    {
        $config = RuntimeConfig::builder('https://shop.example')->build();

        self::assertSame('https://shop.example', $config->protocol->baseUri);
        self::assertSame(UcpProtocolVersion::V20260825, $config->protocol->primaryVersion);
        self::assertSame([UcpProtocolVersion::V20260825], $config->protocol->enabledVersions);
        self::assertSame([Transport::Rest], $config->transport->enabled);
        self::assertGreaterThanOrEqual(60, $config->discovery->profileCacheMaxAge);
        self::assertSame(SignaturePolicy::Log, $config->security->signaturePolicy);
        self::assertSame(PlatformPolicy::Listed, $config->security->platformPolicy);
        self::assertFalse($config->security->responseSigningEnabled);
        self::assertFalse($config->idempotency->required);
        self::assertSame(SignatureAlgorithm::Es256, $config->signingKeys->algorithm);
        self::assertNull($config->tenantId);
    }

    #[Test]
    public function itCarriesTheDefaultsTheZeroPointZeroBundleShipped(): void
    {
        $config = RuntimeConfig::builder('https://shop.example')->build();

        self::assertSame(300, $config->security->signatureMaxLifetimeSeconds);
        self::assertSame(262144, $config->security->maxRequestBodyBytes);
        self::assertSame(600, $config->discovery->platformProfileCacheTtl);
        self::assertSame(1000, $config->discovery->platformProfileCacheMaxEntries);
        self::assertSame(86400, $config->idempotency->ttlSeconds);
        self::assertSame(262144, $config->idempotency->maxStoredResponseBytes);
        self::assertSame(10, $config->webhooks->timeoutSeconds);
        self::assertSame(262144, $config->webhooks->maxResponseBodyBytes);
        self::assertSame(600, $config->oauth->authorizationCodeTtlSeconds);
        self::assertSame('default', $config->signingKeys->defaultKid);
        self::assertSame('P30D', $config->signingKeys->retireAfter);
        self::assertSame('P30D', $config->signingKeys->retiredRetention);
    }

    #[Test]
    public function itReturnsANewBuilderFromEveryWither(): void
    {
        $base = RuntimeConfig::builder('https://shop.example');

        $tenant = $base->withTenantId('tenant-a');
        $security = $base->withSecurity(new SecurityConfig(signaturePolicy: SignaturePolicy::Strict));

        self::assertNotSame($base, $tenant);
        self::assertNull($base->build()->tenantId);
        self::assertSame('tenant-a', $tenant->build()->tenantId);
        self::assertSame(SignaturePolicy::Strict, $security->build()->security->signaturePolicy);
        self::assertSame(SignaturePolicy::Log, $base->build()->security->signaturePolicy);
    }

    #[Test]
    public function itKeepsEarlierChoicesWhenALaterGroupIsReplaced(): void
    {
        $config = RuntimeConfig::builder('https://shop.example')
            ->withTenantId('tenant-a')
            ->withTransport(new TransportConfig([Transport::Rest, Transport::A2a]))
            ->withDiscovery(new DiscoveryConfig(profileCacheMaxAge: 120))
            ->withProtocol(new ProtocolConfig('https://other.example'))
            ->build();

        self::assertSame('tenant-a', $config->tenantId);
        self::assertSame([Transport::Rest, Transport::A2a], $config->transport->enabled);
        self::assertSame(120, $config->discovery->profileCacheMaxAge);
        self::assertSame('https://other.example', $config->protocol->baseUri);
    }

    #[Test]
    public function itReplacesTheRemainingGroups(): void
    {
        $config = RuntimeConfig::builder('https://shop.example')
            ->withIdempotency(new \Ucp\Sdk\Config\IdempotencyConfig(required: true))
            ->withWebhooks(new \Ucp\Sdk\Config\WebhookConfig(timeoutSeconds: 3))
            ->withSigningKeys(new \Ucp\Sdk\Config\SigningKeyConfig(defaultKid: 'rotated'))
            ->withOAuth(new \Ucp\Sdk\Config\OAuthConfig(authorizationCodeTtlSeconds: 30))
            ->build();

        self::assertTrue($config->idempotency->required);
        self::assertSame(3, $config->webhooks->timeoutSeconds);
        self::assertSame('rotated', $config->signingKeys->defaultKid);
        self::assertSame(30, $config->oauth->authorizationCodeTtlSeconds);
    }

    #[Test]
    public function itDerivesATenantConfigFromAConfiguredOneWithoutResettingTheOtherGroups(): void
    {
        $configured = new RuntimeConfig(
            new ProtocolConfig('https://shop.example'),
            new SecurityConfig(responseSigningEnabled: true, signatureMaxLifetimeSeconds: 120),
            new TransportConfig([Transport::Rest, Transport::A2a]),
            new DiscoveryConfig(profileCacheMaxAge: 120),
            new \Ucp\Sdk\Config\IdempotencyConfig(required: true),
            new \Ucp\Sdk\Config\WebhookConfig(timeoutSeconds: 3),
            new \Ucp\Sdk\Config\SigningKeyConfig(defaultKid: 'rotated'),
            new \Ucp\Sdk\Config\OAuthConfig(issuer: 'https://auth.shop.example'),
            'installation',
        );

        $tenant = $configured->toBuilder()
            ->withTenantId('sales-channel-de')
            ->withProtocol(new ProtocolConfig('https://shop.example/de'))
            ->build();

        self::assertSame('sales-channel-de', $tenant->tenantId);
        self::assertSame('https://shop.example/de', $tenant->protocol->baseUri);
        self::assertSame($configured->security, $tenant->security);
        self::assertSame($configured->transport, $tenant->transport);
        self::assertSame($configured->discovery, $tenant->discovery);
        self::assertSame($configured->idempotency, $tenant->idempotency);
        self::assertSame($configured->webhooks, $tenant->webhooks);
        self::assertSame($configured->signingKeys, $tenant->signingKeys);
        self::assertSame($configured->oauth, $tenant->oauth);
        self::assertSame('installation', $configured->tenantId);
        self::assertSame('https://shop.example', $configured->protocol->baseUri);
    }

    #[Test]
    public function itRefusesABlankTenantId(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        RuntimeConfig::builder('https://shop.example')->withTenantId(' ')->build();
    }
}
