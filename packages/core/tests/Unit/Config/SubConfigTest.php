<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Config;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Config\DiscoveryBudget;
use Ucp\Sdk\Config\DiscoveryConfig;
use Ucp\Sdk\Config\IdempotencyConfig;
use Ucp\Sdk\Config\OAuthConfig;
use Ucp\Sdk\Config\SecurityConfig;
use Ucp\Sdk\Config\SigningKeyConfig;
use Ucp\Sdk\Config\TransportConfig;
use Ucp\Sdk\Config\WebhookConfig;
use Ucp\Sdk\Enum\Transport;

#[CoversClass(SecurityConfig::class)]
#[CoversClass(TransportConfig::class)]
#[CoversClass(DiscoveryConfig::class)]
#[CoversClass(DiscoveryBudget::class)]
#[CoversClass(IdempotencyConfig::class)]
#[CoversClass(WebhookConfig::class)]
#[CoversClass(SigningKeyConfig::class)]
#[CoversClass(OAuthConfig::class)]
final class SubConfigTest extends TestCase
{
    #[Test]
    public function itDefaultsTheProfileCacheToTheSpecFloorOrMore(): void
    {
        self::assertGreaterThanOrEqual(DiscoveryConfig::MIN_PROFILE_CACHE_MAX_AGE, (new DiscoveryConfig())->profileCacheMaxAge);
        self::assertSame(60, DiscoveryConfig::MIN_PROFILE_CACHE_MAX_AGE);
    }

    #[Test]
    public function itAcceptsTheProfileCacheFloorItself(): void
    {
        self::assertSame(60, (new DiscoveryConfig(profileCacheMaxAge: 60))->profileCacheMaxAge);
    }

    /**
     * @return iterable<string, array{\Closure(): object}>
     */
    public static function invalidConfigs(): iterable
    {
        yield 'profile cache below the spec floor' => [static fn (): object => new DiscoveryConfig(profileCacheMaxAge: 59)];
        yield 'platform profile cache below the floor' => [static fn (): object => new DiscoveryConfig(platformProfileCacheTtl: 59)];
        yield 'no platform profile cache entries' => [static fn (): object => new DiscoveryConfig(platformProfileCacheMaxEntries: 0)];
        yield 'zero negotiation session ttl' => [static fn (): object => new DiscoveryConfig(negotiationSessionTtl: 0)];
        yield 'zero fetch budget' => [static fn (): object => new DiscoveryBudget(maxFetchesPerWindow: 0)];
        yield 'zero budget window' => [static fn (): object => new DiscoveryBudget(windowSeconds: 0)];
        yield 'zero backoff base' => [static fn (): object => new DiscoveryBudget(backoffBaseSeconds: 0)];
        yield 'zero backoff max' => [static fn (): object => new DiscoveryBudget(backoffMaxSeconds: 0)];
        yield 'backoff base above max' => [static fn (): object => new DiscoveryBudget(backoffBaseSeconds: 100, backoffMaxSeconds: 50)];
        yield 'zero idempotency ttl' => [static fn (): object => new IdempotencyConfig(ttlSeconds: 0)];
        yield 'zero stored response bytes' => [static fn (): object => new IdempotencyConfig(maxStoredResponseBytes: 0)];
        yield 'zero webhook timeout' => [static fn (): object => new WebhookConfig(timeoutSeconds: 0)];
        yield 'zero webhook response bytes' => [static fn (): object => new WebhookConfig(maxResponseBodyBytes: 0)];
        yield 'negative webhook retries' => [static fn (): object => new WebhookConfig(maxRetries: -1)];
        yield 'zero signature lifetime' => [static fn (): object => new SecurityConfig(signatureMaxLifetimeSeconds: 0)];
        yield 'zero request body limit' => [static fn (): object => new SecurityConfig(maxRequestBodyBytes: 0)];
        yield 'blank profile host' => [static fn (): object => new SecurityConfig(allowedProfileHosts: [''])];
        yield 'blank agent domain' => [static fn (): object => new SecurityConfig(allowedAgentDomains: ['agent.example', ' '])];
        yield 'no transport' => [static fn (): object => new TransportConfig([])];
        yield 'mcp without endpoint' => [static fn (): object => new TransportConfig([Transport::Rest, Transport::Mcp])];
        yield 'endpoint for unknown transport' => [static fn (): object => new TransportConfig(endpoints: ['grpc' => 'https://shop.example/grpc'])];
        yield 'blank endpoint' => [static fn (): object => new TransportConfig(endpoints: ['mcp' => ''])];
        yield 'blank embedded origin' => [static fn (): object => new TransportConfig(allowedEmbeddedOrigins: [''])];
        yield 'blank signing kid' => [static fn (): object => new SigningKeyConfig(defaultKid: '')];
        yield 'invalid retire duration' => [static fn (): object => new SigningKeyConfig(retireAfter: '30 days')];
        yield 'invalid retention duration' => [static fn (): object => new SigningKeyConfig(retiredRetention: 'forever')];
        yield 'zero authorization code ttl' => [static fn (): object => new OAuthConfig(authorizationCodeTtlSeconds: 0)];
        yield 'relative issuer' => [static fn (): object => new OAuthConfig(issuer: '/issuer')];
    }

    /**
     * @param \Closure(): object $build
     */
    #[Test]
    #[DataProvider('invalidConfigs')]
    public function itRefusesAnInvalidConfiguration(\Closure $build): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $build();
    }

    #[Test]
    public function itEnablesMcpOnceItHasAnEndpoint(): void
    {
        $config = new TransportConfig([Transport::Rest, Transport::Mcp], ['mcp' => 'https://shop.example/mcp']);

        self::assertTrue($config->isEnabled(Transport::Mcp));
        self::assertFalse($config->isEnabled(Transport::A2a));
    }

    #[Test]
    public function itDropsDuplicateTransports(): void
    {
        self::assertSame([Transport::Rest], (new TransportConfig([Transport::Rest, Transport::Rest]))->enabled);
    }

    #[Test]
    public function itAcceptsAnIssuerOnTheBaseUriShape(): void
    {
        self::assertSame('https://auth.shop.example', (new OAuthConfig(issuer: 'https://auth.shop.example'))->issuer);
    }
}
