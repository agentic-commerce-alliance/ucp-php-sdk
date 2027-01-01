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
use Ucp\Sdk\Enum\PlatformPolicy;
use Ucp\Sdk\Enum\SignatureAlgorithm;
use Ucp\Sdk\Enum\SignaturePolicy;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpProtocolVersion;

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

    #[Test]
    public function itShipsTheDocumentedDefaults(): void
    {
        $budget = new DiscoveryBudget();
        self::assertSame([60, 60, 30, 3600], [$budget->maxFetchesPerWindow, $budget->windowSeconds, $budget->backoffBaseSeconds, $budget->backoffMaxSeconds]);

        $discovery = new DiscoveryConfig();
        self::assertSame([300, 600, 1000, false], [$discovery->profileCacheMaxAge, $discovery->platformProfileCacheTtl, $discovery->platformProfileCacheMaxEntries, $discovery->developmentMode]);
        self::assertEquals(new DiscoveryBudget(), $discovery->budget);

        $idempotency = new IdempotencyConfig();
        self::assertSame([false, 86400, 262144], [$idempotency->required, $idempotency->ttlSeconds, $idempotency->maxStoredResponseBytes]);

        $webhooks = new WebhookConfig();
        self::assertSame([10, 262144, 3], [$webhooks->timeoutSeconds, $webhooks->maxResponseBodyBytes, $webhooks->maxRetries]);

        $keys = new SigningKeyConfig();
        self::assertSame(['default', SignatureAlgorithm::Es256, 'P30D', 'P30D'], [$keys->defaultKid, $keys->algorithm, $keys->retireAfter, $keys->retiredRetention]);

        $oauth = new OAuthConfig();
        self::assertSame([600, null], [$oauth->authorizationCodeTtlSeconds, $oauth->issuer]);

        $security = new SecurityConfig();
        self::assertSame(
            [SignaturePolicy::Log, false, 300, PlatformPolicy::Listed, [], [], 262144, false],
            [$security->signaturePolicy, $security->responseSigningEnabled, $security->signatureMaxLifetimeSeconds, $security->platformPolicy, $security->allowedProfileHosts, $security->allowedAgentDomains, $security->maxRequestBodyBytes, $security->ap2Enabled],
        );

        $transport = new TransportConfig();
        self::assertSame([[Transport::Rest], [], []], [$transport->enabled, $transport->endpoints, $transport->allowedEmbeddedOrigins]);
    }

    #[Test]
    public function itAcceptsEveryLowerBound(): void
    {
        $budget = new DiscoveryBudget(1, 1, 1, 1);
        self::assertSame([1, 1, 1, 1], [$budget->maxFetchesPerWindow, $budget->windowSeconds, $budget->backoffBaseSeconds, $budget->backoffMaxSeconds]);

        $discovery = new DiscoveryConfig(60, 60, 1);
        self::assertSame([60, 60, 1], [$discovery->profileCacheMaxAge, $discovery->platformProfileCacheTtl, $discovery->platformProfileCacheMaxEntries]);

        self::assertSame(1, (new IdempotencyConfig(ttlSeconds: 1, maxStoredResponseBytes: 1))->ttlSeconds);
        self::assertSame(0, (new WebhookConfig(1, 1, 0))->maxRetries);
        self::assertSame(1, (new OAuthConfig(1))->authorizationCodeTtlSeconds);
        self::assertSame(1, (new SecurityConfig(signatureMaxLifetimeSeconds: 1, maxRequestBodyBytes: 1))->maxRequestBodyBytes);
    }

    /**
     * Each case also passes every other check, so the message proves which rule refused it.
     *
     * @return iterable<string, array{\Closure(): object, string}>
     */
    public static function invalidConfigs(): iterable
    {
        yield 'profile cache below the spec floor' => [static fn (): object => new DiscoveryConfig(profileCacheMaxAge: 59), 'DiscoveryConfig::$profileCacheMaxAge must be at least 60, 59 given.'];
        yield 'platform profile cache below the floor' => [static fn (): object => new DiscoveryConfig(platformProfileCacheTtl: 59), 'DiscoveryConfig::$platformProfileCacheTtl must be at least 60, 59 given.'];
        yield 'no platform profile cache entries' => [static fn (): object => new DiscoveryConfig(platformProfileCacheMaxEntries: 0), 'DiscoveryConfig::$platformProfileCacheMaxEntries must be at least 1, 0 given.'];
        yield 'zero fetch budget' => [static fn (): object => new DiscoveryBudget(maxFetchesPerWindow: 0), 'DiscoveryBudget::$maxFetchesPerWindow must be at least 1, 0 given.'];
        yield 'zero budget window' => [static fn (): object => new DiscoveryBudget(windowSeconds: 0), 'DiscoveryBudget::$windowSeconds must be at least 1, 0 given.'];
        yield 'zero backoff base' => [static fn (): object => new DiscoveryBudget(backoffBaseSeconds: 0), 'DiscoveryBudget::$backoffBaseSeconds must be at least 1, 0 given.'];
        yield 'zero backoff max' => [static fn (): object => new DiscoveryBudget(backoffBaseSeconds: 1, backoffMaxSeconds: 0), 'DiscoveryBudget::$backoffMaxSeconds must be at least 1, 0 given.'];
        yield 'backoff base above max' => [static fn (): object => new DiscoveryBudget(backoffBaseSeconds: 51, backoffMaxSeconds: 50), 'DiscoveryBudget::$backoffBaseSeconds must not exceed $backoffMaxSeconds.'];
        yield 'zero idempotency ttl' => [static fn (): object => new IdempotencyConfig(ttlSeconds: 0), 'IdempotencyConfig::$ttlSeconds must be at least 1, 0 given.'];
        yield 'zero stored response bytes' => [static fn (): object => new IdempotencyConfig(maxStoredResponseBytes: 0), 'IdempotencyConfig::$maxStoredResponseBytes must be at least 1, 0 given.'];
        yield 'zero webhook timeout' => [static fn (): object => new WebhookConfig(timeoutSeconds: 0), 'WebhookConfig::$timeoutSeconds must be at least 1, 0 given.'];
        yield 'zero webhook response bytes' => [static fn (): object => new WebhookConfig(maxResponseBodyBytes: 0), 'WebhookConfig::$maxResponseBodyBytes must be at least 1, 0 given.'];
        yield 'negative webhook retries' => [static fn (): object => new WebhookConfig(maxRetries: -1), 'WebhookConfig::$maxRetries must be at least 0, -1 given.'];
        yield 'zero signature lifetime' => [static fn (): object => new SecurityConfig(signatureMaxLifetimeSeconds: 0), 'SecurityConfig::$signatureMaxLifetimeSeconds must be at least 1, 0 given.'];
        yield 'zero request body limit' => [static fn (): object => new SecurityConfig(maxRequestBodyBytes: 0), 'SecurityConfig::$maxRequestBodyBytes must be at least 1, 0 given.'];
        yield 'blank profile host' => [static fn (): object => new SecurityConfig(allowedProfileHosts: ['']), 'SecurityConfig::$allowedProfileHosts must contain only non-empty strings.'];
        yield 'blank agent domain' => [static fn (): object => new SecurityConfig(allowedAgentDomains: ['agent.example', ' ']), 'SecurityConfig::$allowedAgentDomains must contain only non-empty strings.'];
        yield 'no transport' => [static fn (): object => new TransportConfig([]), 'TransportConfig::$enabled must enable at least one transport.'];
        yield 'mcp without endpoint' => [static fn (): object => new TransportConfig([Transport::Rest, Transport::Mcp]), 'The MCP transport requires an explicit "mcp" endpoint.'];
        yield 'endpoint for unknown transport' => [static fn (): object => new TransportConfig(endpoints: ['grpc' => 'https://shop.example/grpc']), 'TransportConfig::$endpoints names unknown transport "grpc".'];
        yield 'blank endpoint' => [static fn (): object => new TransportConfig(endpoints: ['mcp' => '']), 'TransportConfig::$endpoints["mcp"] must not be empty.'];
        yield 'version endpoint for unknown version' => [static fn (): object => new TransportConfig(versionEndpoints: ['2025-01-01' => ['mcp' => 'https://shop.example/mcp']]), 'TransportConfig::$versionEndpoints names unknown protocol version "2025-01-01".'];
        yield 'version endpoint for unknown transport' => [static fn (): object => new TransportConfig(versionEndpoints: ['2026-04-08' => ['grpc' => 'https://shop.example/grpc']]), 'TransportConfig::$versionEndpoints["2026-04-08"] names unknown transport "grpc".'];
        yield 'blank version endpoint' => [static fn (): object => new TransportConfig(versionEndpoints: ['2026-04-08' => ['mcp' => ' ']]), 'TransportConfig::$versionEndpoints["2026-04-08"]["mcp"] must not be empty.'];
        yield 'blank embedded origin' => [static fn (): object => new TransportConfig(allowedEmbeddedOrigins: ['']), 'TransportConfig::$allowedEmbeddedOrigins must contain only non-empty strings.'];
        yield 'blank embedded frame ancestor' => [static fn (): object => new TransportConfig(embeddedFrameAncestors: [' ']), 'TransportConfig::$embeddedFrameAncestors must contain only non-empty strings.'];
        yield 'blank embedded delegation' => [static fn (): object => new TransportConfig(embeddedDelegations: ['']), 'TransportConfig::$embeddedDelegations must contain only non-empty strings.'];
        yield 'blank signing kid' => [static fn (): object => new SigningKeyConfig(defaultKid: ''), 'SigningKeyConfig::$defaultKid must not be empty.'];
        yield 'invalid retire duration' => [static fn (): object => new SigningKeyConfig(retireAfter: '30 days'), 'SigningKeyConfig::$retireAfter must be an ISO 8601 duration'];
        yield 'invalid retention duration' => [static fn (): object => new SigningKeyConfig(retiredRetention: 'forever'), 'SigningKeyConfig::$retiredRetention must be an ISO 8601 duration'];
        yield 'zero authorization code ttl' => [static fn (): object => new OAuthConfig(authorizationCodeTtlSeconds: 0), 'OAuthConfig::$authorizationCodeTtlSeconds must be at least 1, 0 given.'];
        yield 'relative issuer' => [static fn (): object => new OAuthConfig(issuer: '/issuer'), 'OAuthConfig::$issuer must be an absolute http(s) URL'];
    }

    /**
     * @param \Closure(): object $build
     */
    #[Test]
    #[DataProvider('invalidConfigs')]
    public function itRefusesAnInvalidConfiguration(\Closure $build, string $message): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        $build();
    }

    #[Test]
    public function itAcceptsAnEqualBackoffBaseAndMax(): void
    {
        self::assertSame(50, (new DiscoveryBudget(backoffBaseSeconds: 50, backoffMaxSeconds: 50))->backoffBaseSeconds);
    }

    #[Test]
    public function itEnablesMcpOnceItHasAnEndpoint(): void
    {
        $config = new TransportConfig([Transport::Rest, Transport::Mcp], ['mcp' => 'https://shop.example/mcp']);

        self::assertTrue($config->isEnabled(Transport::Mcp));
        self::assertFalse($config->isEnabled(Transport::A2a));
    }

    #[Test]
    public function aVersionsOwnEndpointWinsOverTheSharedOne(): void
    {
        $config = new TransportConfig(
            [Transport::Rest, Transport::Mcp],
            ['mcp' => 'https://shop.example/ucp/mcp'],
            versionEndpoints: ['2026-04-08' => ['mcp' => 'https://shop.example/ucp/2026-04-08/mcp']],
        );

        self::assertSame('https://shop.example/ucp/2026-04-08/mcp', $config->endpointFor(Transport::Mcp, UcpProtocolVersion::V20260408));
        self::assertSame('https://shop.example/ucp/mcp', $config->endpointFor(Transport::Mcp, UcpProtocolVersion::V20260825));
        self::assertNull($config->endpointFor(Transport::Rest, UcpProtocolVersion::V20260408));
    }

    #[Test]
    public function itDropsDuplicateTransports(): void
    {
        self::assertSame([Transport::Rest, Transport::A2a], (new TransportConfig([Transport::Rest, Transport::Rest, Transport::A2a]))->enabled);
    }

    #[Test]
    public function itAcceptsAnIssuerOnTheBaseUriShape(): void
    {
        self::assertSame('https://auth.shop.example', (new OAuthConfig(issuer: 'https://auth.shop.example'))->issuer);
    }
}
