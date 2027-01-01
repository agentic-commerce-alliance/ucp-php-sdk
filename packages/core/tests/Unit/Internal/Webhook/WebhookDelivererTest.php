<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Internal\Webhook;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Config\ProtocolConfig;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Config\SecurityConfig;
use Ucp\Sdk\Config\SigningKeyConfig;
use Ucp\Sdk\Config\TransportConfig;
use Ucp\Sdk\Config\WebhookConfig;
use Ucp\Sdk\Domain\Http\HttpResponse;
use Ucp\Sdk\Domain\Webhook\WebhookDispatchResult;
use Ucp\Sdk\Enum\PlatformPolicy;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Internal\Uuid7;
use Ucp\Sdk\Internal\Webhook\WebhookDeliverer;
use Ucp\Sdk\Repository\ManagedSigningKeyRepositoryInterface;
use Ucp\Sdk\Repository\Record\SigningKeyRecord;
use Ucp\Sdk\Repository\Record\SigningKeyStatus;
use Ucp\Sdk\Security\DefaultSigningKeyManager;
use Ucp\Sdk\Security\Exception\SecurityException;
use Ucp\Sdk\Security\Exception\UnsafeUrlException;
use Ucp\Sdk\Service\ClockInterface;
use Ucp\Sdk\Service\WebhookTransportInterface;

#[CoversClass(WebhookDeliverer::class)]
#[CoversClass(WebhookDispatchResult::class)]
final class WebhookDelivererTest extends TestCase
{
    private const URL = 'https://hooks.agent.example/orders?tenant=7';

    private WebhookTransportInterface $transport;

    private ManagedSigningKeyRepositoryInterface $keys;

    private ClockInterface $clock;

    /** @var list<array{headers: array<string, string>, body: string}> */
    private array $posts = [];

    /** @var list<HttpResponse|\Throwable> */
    private array $answers = [];

    /** @var list<int> */
    private array $sleeps = [];

    /** @var list<SigningKeyRecord> */
    private array $activeKeys = [];

    private SecurityConfig $security;

    private WebhookConfig $webhooks;

    private SigningKeyConfig $signingKeys;

    protected function setUp(): void
    {
        $this->security = new SecurityConfig(allowedAgentDomains: ['agent.example']);
        $this->webhooks = new WebhookConfig(maxRetries: 3);
        $this->signingKeys = new SigningKeyConfig(defaultKid: 'kid-default');
        $this->activeKeys = [$this->record('kid-default')];
        $this->answers = [new HttpResponse(200)];

        $this->clock = $this->createMock(ClockInterface::class);
        $this->clock->method('now')->willReturn(new \DateTimeImmutable('2026-03-01T12:00:00Z'));

        $this->keys = $this->createMock(ManagedSigningKeyRepositoryInterface::class);
        $this->keys->method('active')->willReturnCallback(fn (): array => $this->activeKeys);

        $this->transport = $this->createMock(WebhookTransportInterface::class);
        $this->transport->method('post')->willReturnCallback(function (mixed $target, array $headers, string $body): HttpResponse {
            /** @var array<string, string> $headers */
            $this->posts[] = ['headers' => $headers, 'body' => $body];
            $answer = array_shift($this->answers) ?? new HttpResponse(200);

            if ($answer instanceof \Throwable) {
                throw $answer;
            }

            return $answer;
        });
    }

    #[Test]
    public function aDeliveredWebhookCarriesTheRequiredHeadersAndASpecShapedSignature(): void
    {
        $result = $this->deliver('{"id":"o1"}');

        self::assertTrue($result->delivered);
        self::assertSame(1, $result->attempts);
        self::assertSame(200, $result->statusCode);
        self::assertCount(1, $this->posts);

        $headers = $this->posts[0]['headers'];
        self::assertSame('application/json', $headers['Content-Type']);
        self::assertSame('profile="https://shop.example/.well-known/ucp"', $headers['UCP-Agent']);
        self::assertSame((string) (new \DateTimeImmutable('2026-03-01T12:00:00Z'))->getTimestamp(), $headers['Webhook-Timestamp']);
        self::assertTrue(Uuid7::isValid($headers['Webhook-Id']));
        self::assertSame($headers['Webhook-Id'], $result->webhookId);
        self::assertStringStartsWith('sha-256=:', $headers['Content-Digest']);
        self::assertStringStartsWith('sig1=:', $headers['Signature']);
        self::assertStringStartsWith(
            'sig1=("@method" "@authority" "@path" "@query" "ucp-agent" "content-digest" "content-type" "webhook-id" "webhook-timestamp");',
            $headers['Signature-Input'],
        );
        self::assertStringContainsString(';keyid="kid-default"', $headers['Signature-Input']);
        self::assertStringNotContainsString('alg=', $headers['Signature-Input']);
    }

    #[Test]
    public function aTargetWithoutAQueryDoesNotCoverTheQueryComponent(): void
    {
        $this->deliver('{}', 'https://hooks.agent.example/orders');

        self::assertStringNotContainsString('@query', $this->posts[0]['headers']['Signature-Input']);
    }

    #[Test]
    public function aCallerSuppliedWebhookIdIsUsedAsGiven(): void
    {
        $id = '0190a1b2-c3d4-7e5f-8a6b-7c8d9e0f1a2b';

        self::assertSame($id, $this->deliver('{}', self::URL, $id)->webhookId);
        self::assertSame($id, $this->posts[0]['headers']['Webhook-Id']);
    }

    #[Test]
    public function aWebhookIdThatIsNotAUuidIsRefusedBeforeAnythingIsSent(): void
    {
        try {
            $this->deliver('{}', self::URL, "msg_123\r\nX-Injected: 1");
            self::fail('A non-UUID Webhook-Id must be refused.');
        } catch (UcpProtocolException $error) {
            self::assertSame(ProtocolErrorCode::InternalError, $error->errorCode);
        }

        self::assertSame([], $this->posts);
    }

    #[Test]
    public function aTransientFailureIsRetriedWithTheSameWebhookIdAndAFreshSignature(): void
    {
        $this->answers = [new HttpResponse(503), new HttpResponse(502), new HttpResponse(204)];

        $result = $this->deliver('{"id":"o1"}');

        self::assertTrue($result->delivered);
        self::assertSame(3, $result->attempts);
        self::assertCount(3, $this->posts);
        self::assertCount(1, array_unique(array_map(static fn (array $post): string => $post['headers']['Webhook-Id'], $this->posts)));
        self::assertCount(1, array_unique(array_map(static fn (array $post): string => $post['headers']['Webhook-Timestamp'], $this->posts)));
        self::assertSame([1, 2], $this->sleeps);
        self::assertSame('{"id":"o1"}', $this->posts[2]['body']);
        self::assertStringContainsString('created=', $this->posts[2]['headers']['Signature-Input']);
    }

    #[Test]
    public function aReceiverThatKeepsFailingIsGivenUpOnAfterTheConfiguredRedeliveries(): void
    {
        $this->webhooks = new WebhookConfig(maxRetries: 2);
        $this->answers = [new HttpResponse(500), new HttpResponse(500), new HttpResponse(500), new HttpResponse(500)];

        $result = $this->deliver('{}');

        self::assertFalse($result->delivered);
        self::assertSame(3, $result->attempts);
        self::assertSame(500, $result->statusCode);
        self::assertSame('The receiver answered HTTP 500.', $result->failure);
    }

    #[Test]
    public function zeroRetriesMeansASingleAttempt(): void
    {
        $this->webhooks = new WebhookConfig(maxRetries: 0);
        $this->answers = [new HttpResponse(503)];

        self::assertSame(1, $this->deliver('{}')->attempts);
        self::assertSame([], $this->sleeps);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function retryableStatuses(): iterable
    {
        yield 'request timeout' => [408];
        yield 'too early' => [425];
        yield 'too many requests' => [429];
        yield 'bad gateway' => [502];
    }

    #[Test]
    #[DataProvider('retryableStatuses')]
    public function transientStatusesAreRetried(int $status): void
    {
        $this->answers = [new HttpResponse($status), new HttpResponse(200)];

        self::assertSame(2, $this->deliver('{}')->attempts);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function permanentStatuses(): iterable
    {
        yield 'bad request' => [400];
        yield 'gone' => [410];
        yield 'redirect is not followed' => [302];
    }

    #[Test]
    #[DataProvider('permanentStatuses')]
    public function permanentStatusesAreNotRetried(int $status): void
    {
        $this->answers = [new HttpResponse($status)];

        $result = $this->deliver('{}');

        self::assertFalse($result->delivered);
        self::assertSame(1, $result->attempts);
        self::assertSame($status, $result->statusCode);
        self::assertCount(1, $this->posts);
    }

    #[Test]
    public function aTransportFailureIsRetriedAndReportedWhenItPersists(): void
    {
        $this->webhooks = new WebhookConfig(maxRetries: 1);
        $this->answers = [new \RuntimeException('connection reset'), new \RuntimeException('connection reset')];

        $result = $this->deliver('{}');

        self::assertFalse($result->delivered);
        self::assertSame(2, $result->attempts);
        self::assertNull($result->statusCode);
        self::assertSame('connection reset', $result->failure);
    }

    #[Test]
    public function retryAfterIsHonouredButCapped(): void
    {
        $this->answers = [
            new HttpResponse(429, ['Retry-After' => '3']),
            new HttpResponse(429, ['retry-after' => '3600']),
            new HttpResponse(429, ['Retry-After' => 'Wed, 21 Oct 2026 07:28:00 GMT']),
            new HttpResponse(200),
        ];

        $this->deliver('{}');

        self::assertSame([3, 10, 4], $this->sleeps);
    }

    #[Test]
    public function withoutAnActiveKeyNothingIsSent(): void
    {
        $this->activeKeys = [$this->record('retired', SigningKeyStatus::Retired)];

        try {
            $this->deliver('{}');
            self::fail('Delivery without an active key must fail.');
        } catch (UcpProtocolException $error) {
            self::assertSame(ProtocolErrorCode::InternalError, $error->errorCode);
            self::assertStringContainsString('No active signing key', $error->getMessage());
        }

        self::assertSame([], $this->posts);
    }

    #[Test]
    public function theConfiguredDefaultKeyIsPreferredAmongActiveKeys(): void
    {
        $this->activeKeys = [$this->record('other'), $this->record('kid-default')];

        $this->deliver('{}');

        self::assertStringContainsString('keyid="kid-default"', $this->posts[0]['headers']['Signature-Input']);
    }

    #[Test]
    public function anActiveKeyIsUsedWhenTheDefaultOneIsNotAmongThem(): void
    {
        $this->activeKeys = [$this->record('only')];

        $this->deliver('{}');

        self::assertStringContainsString('keyid="only"', $this->posts[0]['headers']['Signature-Input']);
    }

    #[Test]
    public function aKeyWithAnUnsupportedAlgorithmIsRefused(): void
    {
        $key = $this->record('kid-default');
        $this->activeKeys = [new SigningKeyRecord($key->kid, $key->publicKeyPem, $key->privateKeyPem, 'RS256')];

        $this->expectException(UcpProtocolException::class);
        $this->expectExceptionMessage('unsupported algorithm');

        $this->deliver('{}');
    }

    /**
     * @return iterable<string, array{string, string, PlatformPolicy}>
     */
    public static function refusedTargets(): iterable
    {
        yield 'host outside allowedAgentDomains' => ['https://evil.example/hook', '93.184.216.34', PlatformPolicy::Listed];
        yield 'plain http' => ['http://hooks.agent.example/hook', '93.184.216.34', PlatformPolicy::Listed];
        yield 'listed host resolving to a private address' => ['https://hooks.agent.example/hook', '10.0.0.5', PlatformPolicy::Listed];
        yield 'listed host resolving to loopback' => ['https://hooks.agent.example/hook', '127.0.0.1', PlatformPolicy::Listed];
        yield 'listed host resolving to the metadata address' => ['https://hooks.agent.example/hook', '169.254.169.254', PlatformPolicy::Listed];
        yield 'private address under the open policy' => ['https://anything.example/hook', '192.168.1.10', PlatformPolicy::All];
        yield 'literal loopback address' => ['https://127.0.0.1/hook', '93.184.216.34', PlatformPolicy::All];
    }

    #[Test]
    #[DataProvider('refusedTargets')]
    public function theUrlSafetyValidatorRefusesUnsafeTargetsBeforeAnythingIsSent(string $url, string $resolvesTo, PlatformPolicy $policy): void
    {
        $this->security = new SecurityConfig(platformPolicy: $policy, allowedAgentDomains: ['agent.example']);

        $this->expectException(SecurityException::class);

        try {
            $this->deliver('{}', $url, null, $resolvesTo);
        } finally {
            self::assertSame([], $this->posts);
        }
    }

    #[Test]
    public function theOpenPolicyAllowsAnyPublicHost(): void
    {
        $this->security = new SecurityConfig(platformPolicy: PlatformPolicy::All);

        self::assertTrue($this->deliver('{}', 'https://anything.example/hook')->delivered);
    }

    #[Test]
    public function aSubdomainOfAnAllowedAgentDomainIsAllowedButASuffixLookalikeIsNot(): void
    {
        self::assertTrue($this->deliver('{}', 'https://a.b.agent.example/hook')->delivered);

        $this->expectException(UnsafeUrlException::class);

        $this->deliver('{}', 'https://notagent.example/hook');
    }

    #[Test]
    public function aSuppliedEventTimeIsSentInsteadOfTheCurrentTimeWhileTheSignatureStaysFresh(): void
    {
        $occurredAt = new \DateTimeImmutable('2026-02-28T08:30:00Z');

        $this->deliver('{}', occurredAt: $occurredAt);

        $headers = $this->posts[0]['headers'];
        self::assertSame((string) $occurredAt->getTimestamp(), $headers['Webhook-Timestamp']);
        self::assertStringContainsString(
            ';created=' . (new \DateTimeImmutable('2026-03-01T12:00:00Z'))->getTimestamp(),
            $headers['Signature-Input'],
        );
    }

    private function deliver(string $body, string $url = self::URL, ?string $webhookId = null, string $resolvesTo = '93.184.216.34', ?\DateTimeImmutable $occurredAt = null): WebhookDispatchResult
    {
        $config = new RuntimeConfig(
            new ProtocolConfig('https://shop.example'),
            $this->security,
            new TransportConfig([Transport::Rest]),
            webhooks: $this->webhooks,
            signingKeys: $this->signingKeys,
        );
        $deliverer = new WebhookDeliverer(
            $this->transport,
            $this->keys,
            $this->clock,
            function (int $seconds): void {
                $this->sleeps[] = $seconds;
            },
            static fn (string $host): array => [$resolvesTo],
        );

        return $deliverer->deliver($url, $body, $webhookId, $config, $occurredAt);
    }

    private function record(string $kid, SigningKeyStatus $status = SigningKeyStatus::Active): SigningKeyRecord
    {
        $key = (new DefaultSigningKeyManager())->generate($kid);

        return new SigningKeyRecord($kid, $key->publicKeyPem, $key->privateKeyPem, 'ES256', status: $status);
    }
}
