<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Internal\Discovery;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Config\DiscoveryBudget;
use Ucp\Sdk\Config\DiscoveryConfig;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Config\SecurityConfig;
use Ucp\Sdk\Enum\PlatformPolicy;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Internal\Discovery\DefaultAgentKeyDirectoryFetcher;
use Ucp\Sdk\Internal\Discovery\DefaultAgentProfileFetcher;
use Ucp\Sdk\Internal\Discovery\DiscoveryDocumentFetcher;
use Ucp\Sdk\Protocol\ProfileWireCodecInterface;
use Ucp\Sdk\Protocol\SchemaReference;
use Ucp\Sdk\Protocol\Version\V20260825\ProfileCodec;
use Ucp\Sdk\Repository\DiscoveryBudgetRepositoryInterface;
use Ucp\Sdk\Repository\PlatformProfileCacheRepositoryInterface;
use Ucp\Sdk\Repository\Record\CachedDocument;
use Ucp\Sdk\Service\ClockInterface;
use Ucp\Sdk\Service\DiscoveryHttpClientInterface;
use Ucp\Sdk\Service\DiscoveryHttpResponse;
use Ucp\Sdk\Service\SchemaValidatorInterface;
use Ucp\Sdk\Service\SchemaViolation;

#[CoversClass(DiscoveryDocumentFetcher::class)]
#[CoversClass(DefaultAgentProfileFetcher::class)]
#[CoversClass(DefaultAgentKeyDirectoryFetcher::class)]
#[CoversClass(DiscoveryHttpResponse::class)]
final class DiscoveryFetcherTest extends TestCase
{
    private const PROFILE_URI = 'https://agent.example/profile.json';

    private const VALID_PROFILE_JSON = '{"ucp":{"version":"2026-08-25","services":{},"capabilities":{},"payment_handlers":{}}}';

    /** @var DiscoveryHttpClientInterface&MockObject */
    private DiscoveryHttpClientInterface $http;

    /** @var PlatformProfileCacheRepositoryInterface&MockObject */
    private PlatformProfileCacheRepositoryInterface $cache;

    /** @var DiscoveryBudgetRepositoryInterface&MockObject */
    private DiscoveryBudgetRepositoryInterface $budget;

    private int $now = 1_700_000_000;

    private DiscoveryDocumentFetcher $fetcher;

    protected function setUp(): void
    {
        $this->http = $this->createMock(DiscoveryHttpClientInterface::class);
        $this->cache = $this->createMock(PlatformProfileCacheRepositoryInterface::class);
        $this->budget = $this->createMock(DiscoveryBudgetRepositoryInterface::class);

        $clock = $this->createMock(ClockInterface::class);
        $clock->method('now')->willReturnCallback(fn (): \DateTimeImmutable => (new \DateTimeImmutable())->setTimestamp($this->now));

        $this->fetcher = new DiscoveryDocumentFetcher(
            $this->http,
            $this->cache,
            $this->budget,
            $clock,
            static fn (): array => ['93.184.216.34'],
        );
    }

    #[Test]
    public function itReturnsAFreshCachedDocumentWithoutCallingHttp(): void
    {
        $this->cache->method('find')->with(self::PROFILE_URI, 'tenant-a')->willReturn(new CachedDocument(self::PROFILE_URI, self::VALID_PROFILE_JSON, $this->now + 120, '"v1"'));
        $this->http->expects(self::never())->method('get');

        $document = $this->fetcher->fetch(self::PROFILE_URI, $this->config(tenantId: 'tenant-a'));

        self::assertSame('2026-08-25', $this->versionOf($document));
    }

    #[Test]
    public function itFetchesFromOriginAndStoresWithClampedCacheControl(): void
    {
        $this->cache->method('find')->willReturn(null);
        $this->http->expects(self::once())->method('get')->with(
            self::PROFILE_URI,
            ['Accept' => 'application/json'],
            5,
            1048576,
            ['agent.example' => '93.184.216.34'],
        )->willReturn(new DiscoveryHttpResponse(200, ['Cache-Control' => 'public, max-age=10', 'ETag' => '"e1"'], self::VALID_PROFILE_JSON));

        $saved = null;
        $this->cache->expects(self::once())->method('save')->willReturnCallback(static function (CachedDocument $doc) use (&$saved): void {
            $saved = $doc;
        });

        $document = $this->fetcher->fetch(self::PROFILE_URI, $this->config());

        self::assertSame('2026-08-25', $this->versionOf($document));
        self::assertInstanceOf(CachedDocument::class, $saved);
        self::assertSame($this->now + DiscoveryConfig::MIN_PROFILE_CACHE_MAX_AGE, $saved->expiresAt);
        self::assertSame('"e1"', $saved->etag);
    }

    #[Test]
    public function itRevalidatesStaleCacheUsingIfNoneMatchAndRefreshesOn304(): void
    {
        $stale = new CachedDocument(self::PROFILE_URI, self::VALID_PROFILE_JSON, $this->now - 5, '"e1"');
        $this->cache->method('find')->willReturn($stale);
        $this->http->expects(self::once())->method('get')->with(
            self::PROFILE_URI,
            ['Accept' => 'application/json', 'If-None-Match' => '"e1"'],
            5,
            1048576,
            ['agent.example' => '93.184.216.34'],
        )->willReturn(new DiscoveryHttpResponse(304, ['Cache-Control' => 'no-cache'], ''));

        $saved = null;
        $this->cache->expects(self::once())->method('save')->willReturnCallback(static function (CachedDocument $doc) use (&$saved): void {
            $saved = $doc;
        });

        $document = $this->fetcher->fetch(self::PROFILE_URI, $this->config());

        self::assertSame('2026-08-25', $this->versionOf($document));
        self::assertInstanceOf(CachedDocument::class, $saved);
        self::assertSame('"e1"', $saved->etag);
        self::assertSame($this->now + DiscoveryConfig::MIN_PROFILE_CACHE_MAX_AGE, $saved->expiresAt);
    }

    #[Test]
    public function itUsesConfiguredCeilingWhenNoCacheControlHeaderIsPresent(): void
    {
        $this->cache->method('find')->willReturn(null);
        $this->http->method('get')->willReturn(new DiscoveryHttpResponse(200, [], self::VALID_PROFILE_JSON));

        $saved = null;
        $this->cache->expects(self::once())->method('save')->willReturnCallback(static function (CachedDocument $doc) use (&$saved): void {
            $saved = $doc;
        });

        $this->fetcher->fetch(self::PROFILE_URI, $this->config());

        self::assertInstanceOf(CachedDocument::class, $saved);
        self::assertSame($this->now + 300, $saved->expiresAt);
        self::assertNull($saved->etag);
    }

    #[Test]
    public function itServesStaleCacheWhenOriginReturnsAnErrorStatus(): void
    {
        $stale = new CachedDocument(self::PROFILE_URI, self::VALID_PROFILE_JSON, $this->now - 10, '"e1"');
        $this->cache->method('find')->willReturn($stale);
        $this->http->method('get')->willReturn(new DiscoveryHttpResponse(503, [], 'down'));

        $document = $this->fetcher->fetch(self::PROFILE_URI, $this->config());

        self::assertSame('2026-08-25', $this->versionOf($document));
    }

    #[Test]
    public function itThrowsProfileUnreachableWhenOriginFailsWithoutCachedCopy(): void
    {
        $this->cache->method('find')->willReturn(null);
        $this->http->method('get')->willReturn(new DiscoveryHttpResponse(502, [], 'bad gateway'));

        try {
            $this->fetcher->fetch(self::PROFILE_URI, $this->config());
            self::fail('Expected profile_unreachable.');
        } catch (UcpProtocolException $exception) {
            self::assertSame(ProtocolErrorCode::ProfileUnreachable, $exception->errorCode);
        }
    }

    #[Test]
    public function itRejectsNonJsonAndJsonArrayBodiesAsProfileMalformed(): void
    {
        $this->cache->method('find')->willReturn(null);
        $this->http->method('get')->willReturnOnConsecutiveCalls(
            new DiscoveryHttpResponse(200, [], 'not-json'),
            new DiscoveryHttpResponse(200, [], '[1,2,3]'),
        );

        foreach (['invalid json', 'json array'] as $case) {
            try {
                $this->fetcher->fetch(self::PROFILE_URI, $this->config());
                self::fail('Expected profile_malformed for ' . $case);
            } catch (UcpProtocolException $exception) {
                self::assertSame(ProtocolErrorCode::ProfileMalformed, $exception->errorCode);
            }
        }
    }

    #[Test]
    public function itEnforcesDiscoveryBudgetAndBackoffForUnlistedHosts(): void
    {
        $config = $this->config(policy: PlatformPolicy::All, allowedHosts: ['trusted.example']);
        $this->cache->method('find')->willReturn(null);
        $this->budget->method('retryAfter')->willReturn($this->now + 25);
        $this->http->expects(self::never())->method('get');

        try {
            $this->fetcher->fetch(self::PROFILE_URI, $config);
            self::fail('Expected service_unavailable.');
        } catch (UcpProtocolException $exception) {
            self::assertSame(ProtocolErrorCode::ServiceUnavailable, $exception->errorCode);
            self::assertSame(25, $exception->retryAfterSeconds);
        }
    }

    #[Test]
    public function itServesStaleCacheWhenUnlistedWindowBudgetIsExhausted(): void
    {
        $config = $this->config(policy: PlatformPolicy::All, allowedHosts: ['trusted.example']);
        $this->cache->method('find')->willReturn(new CachedDocument(self::PROFILE_URI, self::VALID_PROFILE_JSON, $this->now - 10));
        $this->budget->method('retryAfter')->willReturn(null);
        $this->budget->method('countFetch')->willReturn(999);
        $this->http->expects(self::never())->method('get');

        $document = $this->fetcher->fetch(self::PROFILE_URI, $config);

        self::assertSame('2026-08-25', $this->versionOf($document));
    }

    #[Test]
    public function itRecordsExponentialBackoffOnUnlistedFetchFailureAndClearsOnSuccess(): void
    {
        $config = $this->config(policy: PlatformPolicy::All, allowedHosts: ['trusted.example']);
        $this->cache->method('find')->willReturn(null);
        $this->budget->method('retryAfter')->willReturn(null);
        $this->budget->method('countFetch')->willReturn(1);
        $this->budget->expects(self::once())->method('recordFailure')->willReturn(3);
        $this->budget->expects(self::once())->method('extendBackoff')->with(self::PROFILE_URI, $this->now + 40, null);
        $this->budget->expects(self::once())->method('clearFailures')->with(self::PROFILE_URI, null);

        $this->http->method('get')->willReturnOnConsecutiveCalls(
            new DiscoveryHttpResponse(500, [], 'boom'),
            new DiscoveryHttpResponse(200, [], self::VALID_PROFILE_JSON),
        );

        try {
            $this->fetcher->fetch(self::PROFILE_URI, $config);
            self::fail('Expected failure on first attempt.');
        } catch (UcpProtocolException $exception) {
            self::assertSame(ProtocolErrorCode::ProfileUnreachable, $exception->errorCode);
        }

        $document = $this->fetcher->fetch(self::PROFILE_URI, $config);
        self::assertSame('2026-08-25', $this->versionOf($document));
    }

    #[Test]
    public function defaultAgentProfileFetcherValidatesAgainstSchemaWhenConfiguredAndDecodes(): void
    {
        $this->cache->method('find')->willReturn(null);
        $this->http->method('get')->willReturn(new DiscoveryHttpResponse(200, [], self::VALID_PROFILE_JSON));

        $validator = $this->createMock(SchemaValidatorInterface::class);
        $validator->expects(self::once())->method('validate')->with(
            UcpProtocolVersion::V20260825,
            self::callback(static fn (SchemaReference $ref): bool => $ref->path === 'profile.json#/$defs/platform_schema'),
            self::isInstanceOf(\stdClass::class),
        )->willReturn([]);

        $profile = (new DefaultAgentProfileFetcher($this->fetcher, $validator))->fetch(self::PROFILE_URI, $this->config(), new ProfileCodec());

        self::assertSame(self::PROFILE_URI, $profile->uri);
        self::assertSame('2026-08-25', $profile->version);
    }

    #[Test]
    public function defaultAgentProfileFetcherRejectsSchemaViolationsAsProfileMalformed(): void
    {
        $this->cache->method('find')->willReturn(null);
        $this->http->method('get')->willReturn(new DiscoveryHttpResponse(200, [], self::VALID_PROFILE_JSON));

        $validator = $this->createMock(SchemaValidatorInterface::class);
        $validator->method('validate')->willReturn([new SchemaViolation('$.ucp', 'Missing required property')]);

        try {
            (new DefaultAgentProfileFetcher($this->fetcher, $validator))->fetch(self::PROFILE_URI, $this->config(), new ProfileCodec());
            self::fail('Expected profile_malformed.');
        } catch (UcpProtocolException $exception) {
            self::assertSame(ProtocolErrorCode::ProfileMalformed, $exception->errorCode);
            self::assertSame([['path' => '$.ucp', 'content' => 'Missing required property']], $exception->details);
        }
    }

    #[Test]
    public function defaultAgentProfileFetcherValidatesAProfileNestedToTheDepthLimit(): void
    {
        // 62 arrays under a top-level key make a document exactly 64 levels deep.
        $deepest = '{"ucp":{"version":"2026-08-25","services":{},"capabilities":{},"payment_handlers":{}},"x":' . str_repeat('[', 62) . str_repeat(']', 62) . '}';
        $this->cache->method('find')->willReturn(null);
        $this->http->method('get')->willReturn(new DiscoveryHttpResponse(200, [], $deepest));

        $validator = $this->createMock(SchemaValidatorInterface::class);
        $validator->expects(self::once())->method('validate')->willReturn([]);

        $profile = (new DefaultAgentProfileFetcher($this->fetcher, $validator))->fetch(self::PROFILE_URI, $this->config(), new ProfileCodec());

        self::assertSame('2026-08-25', $profile->version);
    }

    #[Test]
    public function defaultAgentProfileFetcherRejectsAProfileNestedPastTheDepthLimit(): void
    {
        $tooDeep = '{"ucp":{"version":"2026-08-25","services":{},"capabilities":{},"payment_handlers":{}},"x":' . str_repeat('[', 63) . str_repeat(']', 63) . '}';
        $this->cache->method('find')->willReturn(null);
        $this->http->method('get')->willReturn(new DiscoveryHttpResponse(200, [], $tooDeep));

        $validator = $this->createMock(SchemaValidatorInterface::class);
        $validator->expects(self::never())->method('validate');

        try {
            (new DefaultAgentProfileFetcher($this->fetcher, $validator))->fetch(self::PROFILE_URI, $this->config(), new ProfileCodec());
            self::fail('Expected profile_malformed.');
        } catch (UcpProtocolException $exception) {
            self::assertSame(ProtocolErrorCode::ProfileMalformed, $exception->errorCode);
        }
    }

    #[Test]
    public function defaultAgentProfileFetcherRejectsNonProfileCodecOutput(): void
    {
        $this->cache->method('find')->willReturn(null);
        $this->http->method('get')->willReturn(new DiscoveryHttpResponse(200, [], self::VALID_PROFILE_JSON));

        $codec = $this->createMock(ProfileWireCodecInterface::class);
        $codec->method('decode')->willReturn(new \stdClass());

        try {
            (new DefaultAgentProfileFetcher($this->fetcher))->fetch(self::PROFILE_URI, $this->config(), $codec);
            self::fail('Expected profile_malformed.');
        } catch (UcpProtocolException $exception) {
            self::assertSame(ProtocolErrorCode::ProfileMalformed, $exception->errorCode);
        }
    }

    #[Test]
    public function defaultAgentKeyDirectoryFetcherRestrictsToAllowedAgentDomains(): void
    {
        $this->cache->method('find')->willReturn(null);
        $jwk = '{"keys":[{"kid":"k1","kty":"OKP","crv":"Ed25519","x":"11qYAYKxCrfVS_7TyWQHOg7hcvPapiMlrwIaaPcHURo"}]}';
        $this->http->method('get')->willReturn(new DiscoveryHttpResponse(200, [], $jwk));

        $config = RuntimeConfig::builder('https://shop.example')
            ->withSecurity(new SecurityConfig(
                platformPolicy: PlatformPolicy::Listed,
                allowedProfileHosts: ['other.example'],
                allowedAgentDomains: ['agent.example'],
            ))
            ->build();

        $directory = (new DefaultAgentKeyDirectoryFetcher($this->fetcher))->fetch('https://agent.example/.well-known/http-message-signatures-directory', $config);

        self::assertCount(1, $directory->keys);
        self::assertSame('k1', $directory->keys[0]->kid);
    }

    #[Test]
    public function discoveryHttpResponseLooksUpHeadersCaseInsensitively(): void
    {
        $response = new DiscoveryHttpResponse(200, ['Content-Type' => 'application/json', 'ETag' => '"abc"'], '{}');

        self::assertSame('application/json', $response->header('content-type'));
        self::assertSame('"abc"', $response->header('ETAG'));
        self::assertNull($response->header('x-missing'));
    }

    /**
     * @param list<string> $allowedHosts
     */
    private function config(
        PlatformPolicy $policy = PlatformPolicy::Listed,
        array $allowedHosts = ['agent.example'],
        ?string $tenantId = null,
    ): RuntimeConfig {
        $builder = RuntimeConfig::builder('https://shop.example')
            ->withSecurity(new SecurityConfig(platformPolicy: $policy, allowedProfileHosts: $allowedHosts))
            ->withDiscovery(new DiscoveryConfig(
                platformProfileCacheTtl: 300,
                budget: new DiscoveryBudget(maxFetchesPerWindow: 5, windowSeconds: 60, backoffBaseSeconds: 10, backoffMaxSeconds: 120),
            ));

        if ($tenantId !== null) {
            $builder = $builder->withTenantId($tenantId);
        }

        return $builder->build();
    }

    /**
     * @param array<string, mixed> $document
     */
    private function versionOf(array $document): ?string
    {
        return is_array($document['ucp'] ?? null) && is_string($document['ucp']['version'] ?? null)
            ? $document['ucp']['version']
            : null;
    }
}
