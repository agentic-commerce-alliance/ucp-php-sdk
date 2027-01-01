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
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpCapability;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Event\OrderWebhookDispatchedEvent;
use Ucp\Sdk\Internal\Uuid7;
use Ucp\Sdk\Internal\Webhook\DefaultOrderWebhookPublisher;
use Ucp\Sdk\Internal\Webhook\WebhookDeliverer;
use Ucp\Sdk\Protocol\ProtocolPackInterface;
use Ucp\Sdk\Protocol\ProtocolPackRegistry;
use Ucp\Sdk\Protocol\SchemaDirection;
use Ucp\Sdk\Protocol\SchemaReference;
use Ucp\Sdk\Protocol\Version\V20260408\OrderCodec as OrderCodec20260408;
use Ucp\Sdk\Protocol\Version\V20260825\OrderCodec as OrderCodec20260825;
use Ucp\Sdk\Provider\Extension\OrderWebhookEnricherInterface;
use Ucp\Sdk\Repository\ManagedSigningKeyRepositoryInterface;
use Ucp\Sdk\Repository\Record\SigningKeyRecord;
use Ucp\Sdk\Security\DefaultSigningKeyManager;
use Ucp\Sdk\Security\Exception\SecurityException;
use Ucp\Sdk\Service\ClockInterface;
use Ucp\Sdk\Service\EventDispatcherInterface;
use Ucp\Sdk\Service\SchemaValidatorInterface;
use Ucp\Sdk\Service\SchemaViolation;
use Ucp\Sdk\Service\WebhookTransportInterface;
use Ucp\Sdk\Tests\Support\OrderFixtures;
use Ucp\Sdk\Tests\Support\PinnedSchema;
use Ucp\Sdk\Tests\Support\PinnedSchemaValidator;
use Ucp\Sdk\Tests\Support\WireJson;

#[CoversClass(DefaultOrderWebhookPublisher::class)]
final class DefaultOrderWebhookPublisherTest extends TestCase
{
    private const URL = 'https://hooks.agent.example/orders';

    private ProtocolPackRegistry $packs;

    private WebhookTransportInterface $transport;

    private ManagedSigningKeyRepositoryInterface $keys;

    private EventDispatcherInterface $events;

    private SchemaValidatorInterface $validator;

    private SecurityConfig $security;

    /** @var list<array{headers: array<string, string>, body: string}> */
    private array $posts = [];

    /** @var list<HttpResponse> */
    private array $answers = [];

    /** @var list<object> */
    private array $dispatched = [];

    /** @var list<SigningKeyRecord> */
    private array $activeKeys = [];

    /** @var list<OrderWebhookEnricherInterface> */
    private array $enrichers = [];

    protected function setUp(): void
    {
        $this->security = new SecurityConfig(allowedAgentDomains: ['agent.example']);
        $this->validator = new PinnedSchemaValidator();
        $this->answers = [];
        $key = (new DefaultSigningKeyManager())->generate('kid-1');
        $this->activeKeys = [new SigningKeyRecord('kid-1', $key->publicKeyPem, $key->privateKeyPem, 'ES256')];

        $this->packs = new ProtocolPackRegistry([
            $this->pack(UcpProtocolVersion::V20260825, new OrderCodec20260825()),
            $this->pack(UcpProtocolVersion::V20260408, new OrderCodec20260408()),
        ]);

        $this->keys = $this->createMock(ManagedSigningKeyRepositoryInterface::class);
        $this->keys->method('active')->willReturnCallback(fn (): array => $this->activeKeys);

        $this->transport = $this->createMock(WebhookTransportInterface::class);
        $this->transport->method('post')->willReturnCallback(function (mixed $target, array $headers, string $body): HttpResponse {
            /** @var array<string, string> $headers */
            $this->posts[] = ['headers' => $headers, 'body' => $body];

            return array_shift($this->answers) ?? new HttpResponse(200);
        });

        $this->events = $this->createMock(EventDispatcherInterface::class);
        $this->events->method('dispatch')->willReturnCallback(function (object $event): object {
            $this->dispatched[] = $event;

            return $event;
        });
    }

    /**
     * @return iterable<string, array{UcpProtocolVersion}>
     */
    public static function versions(): iterable
    {
        yield '2026-08-25' => [UcpProtocolVersion::V20260825];
        yield '2026-04-08' => [UcpProtocolVersion::V20260408];
    }

    #[Test]
    #[DataProvider('versions')]
    public function theSentBodyIsTheFullOrderDocumentAndValidatesAgainstThePinnedSchema(UcpProtocolVersion $version): void
    {
        $result = $this->publisher()->publish(OrderFixtures::order(), self::URL, $this->config(), null, $version);

        self::assertTrue($result->delivered);
        self::assertCount(1, $this->posts);

        $body = $this->posts[0]['body'];
        $document = WireJson::object($body);

        self::assertSame([], PinnedSchema::violations($version->value, 'shopping/order.json', $body));
        self::assertSame('order_abc123', WireJson::at($document, 'id'));
        self::assertSame($version->value, WireJson::at($document, 'ucp', 'version'));
        self::assertFalse(WireJson::has($document, 'ucp', 'status'));
        self::assertTrue(WireJson::has($document, 'ucp', 'capabilities'));
    }

    #[Test]
    public function theTargetVersionDefaultsToThePrimaryVersionOfTheConfiguration(): void
    {
        $this->publisher()->publish(OrderFixtures::order(), self::URL, $this->config(UcpProtocolVersion::V20260408));

        $document = WireJson::object($this->posts[0]['body']);

        self::assertSame('2026-04-08', WireJson::at($document, 'ucp', 'version'));
        self::assertFalse(WireJson::has($document, 'policies'));
    }

    #[Test]
    public function twoPublishesGetDistinctWebhookIds(): void
    {
        $publisher = $this->publisher();

        $first = $publisher->publish(OrderFixtures::order(), self::URL, $this->config());
        $second = $publisher->publish(OrderFixtures::order(), self::URL, $this->config());

        self::assertNotSame($first->webhookId, $second->webhookId);
        self::assertTrue(Uuid7::isValid($first->webhookId));
        self::assertTrue(Uuid7::isValid($second->webhookId));
        self::assertNotSame($this->posts[0]['headers']['Webhook-Id'], $this->posts[1]['headers']['Webhook-Id']);
    }

    #[Test]
    public function aRetryAfterA503ReusesTheWebhookIdOfTheFirstAttempt(): void
    {
        $this->answers = [new HttpResponse(503), new HttpResponse(200)];

        $result = $this->publisher()->publish(OrderFixtures::order(), self::URL, $this->config());

        self::assertTrue($result->delivered);
        self::assertSame(2, $result->attempts);
        self::assertCount(2, $this->posts);
        self::assertSame($this->posts[0]['headers']['Webhook-Id'], $this->posts[1]['headers']['Webhook-Id']);
        self::assertSame($result->webhookId, $this->posts[1]['headers']['Webhook-Id']);
        self::assertSame($this->posts[0]['body'], $this->posts[1]['body']);
    }

    #[Test]
    public function aCallerSuppliedEventIdBecomesTheWebhookId(): void
    {
        $id = '0190a1b2-c3d4-7e5f-8a6b-7c8d9e0f1a2b';

        $result = $this->publisher()->publish(OrderFixtures::order(), self::URL, $this->config(), $id);

        self::assertSame($id, $result->webhookId);
    }

    #[Test]
    public function aCallerSuppliedEventTimeBecomesTheWebhookTimestamp(): void
    {
        $occurredAt = new \DateTimeImmutable('2026-02-28T08:30:00Z');

        $this->publisher()->publish(OrderFixtures::order(), self::URL, $this->config(), occurredAt: $occurredAt);

        self::assertSame((string) $occurredAt->getTimestamp(), $this->posts[0]['headers']['Webhook-Timestamp']);
    }

    #[Test]
    public function publishingWithoutAnActiveSigningKeyFailsAndSendsNothing(): void
    {
        $this->activeKeys = [];

        try {
            $this->publisher()->publish(OrderFixtures::order(), self::URL, $this->config());
            self::fail('Publishing without a key must fail.');
        } catch (UcpProtocolException $error) {
            self::assertSame(ProtocolErrorCode::InternalError, $error->errorCode);
        }

        self::assertSame([], $this->posts);
        self::assertSame([], $this->dispatched);
    }

    #[Test]
    public function aTargetOutsideTheAllowedAgentDomainsIsRefusedAndNothingIsSent(): void
    {
        $this->expectException(SecurityException::class);

        try {
            $this->publisher()->publish(OrderFixtures::order(), 'https://evil.example/orders', $this->config());
        } finally {
            self::assertSame([], $this->posts);
        }
    }

    #[Test]
    public function aDocumentThatViolatesTheSchemaIsNeverSent(): void
    {
        $this->validator = $this->createMock(SchemaValidatorInterface::class);
        $this->validator->method('validate')->willReturn([new SchemaViolation('/id', 'is required')]);

        try {
            $this->publisher()->publish(OrderFixtures::order(), self::URL, $this->config());
            self::fail('An invalid document must not be sent.');
        } catch (UcpProtocolException $error) {
            self::assertSame(ProtocolErrorCode::InternalError, $error->errorCode);
            self::assertStringContainsString('violates shopping/order.json', $error->getMessage());
            self::assertSame([['path' => '/id', 'content' => 'is required']], $error->details);
        }

        self::assertSame([], $this->posts);
    }

    #[Test]
    public function theValidatorIsAskedAboutTheGetOrderResponseSchemaOfTheTargetVersion(): void
    {
        $this->validator = $this->createMock(SchemaValidatorInterface::class);
        $this->validator->expects(self::once())->method('validate')
            ->with(
                UcpProtocolVersion::V20260408,
                self::callback(static fn (SchemaReference $schema): bool => $schema->path === 'shopping/order.json' && $schema->direction === SchemaDirection::Response),
                self::isInstanceOf(\stdClass::class),
            )
            ->willReturn([]);

        $this->publisher()->publish(OrderFixtures::order(), self::URL, $this->config(), null, UcpProtocolVersion::V20260408);
    }

    #[Test]
    public function anEnricherMayAddMembersButNeverOverwriteTheOrderOrTheEnvelope(): void
    {
        $enricher = $this->createMock(OrderWebhookEnricherInterface::class);
        $enricher->method('extend')->willReturn(['id' => 'hijacked', 'ucp' => ['version' => 'x'], 'extra_note' => 'hello']);
        $this->enrichers = [$enricher];
        $this->validator = $this->createMock(SchemaValidatorInterface::class);
        $this->validator->method('validate')->willReturn([]);

        $this->publisher()->publish(OrderFixtures::order(), self::URL, $this->config());

        $document = WireJson::object($this->posts[0]['body']);
        self::assertSame('order_abc123', WireJson::at($document, 'id'));
        self::assertSame('2026-08-25', WireJson::at($document, 'ucp', 'version'));
        self::assertSame('hello', WireJson::at($document, 'extra_note'));
    }

    #[Test]
    public function theOutcomeIsAnnouncedOnTheEventDispatcher(): void
    {
        $this->answers = [new HttpResponse(410)];

        $result = $this->publisher()->publish(OrderFixtures::order(), self::URL, $this->config());

        self::assertFalse($result->delivered);
        self::assertCount(1, $this->dispatched);
        $event = $this->dispatched[0];
        self::assertInstanceOf(OrderWebhookDispatchedEvent::class, $event);
        self::assertSame('order_abc123', $event->orderId);
        self::assertSame('order.snapshot', $event->eventType);
        self::assertSame(self::URL, $event->endpoint);
        self::assertFalse($event->delivered);
        self::assertSame(1, $event->attempts);
    }

    #[Test]
    public function theSignedRequestIsExportedForTheIndependentVerifierWhenAskedTo(): void
    {
        $this->publisher()->publish(OrderFixtures::order(), self::URL . '?tenant=7', $this->config());

        $export = [
            'method' => 'POST',
            'url' => self::URL . '?tenant=7',
            'headers' => $this->posts[0]['headers'],
            'body' => $this->posts[0]['body'],
            'kid' => $this->activeKeys[0]->kid,
            'public_key_pem' => $this->activeKeys[0]->publicKeyPem,
        ];

        self::assertSame(['method', 'url', 'headers', 'body', 'kid', 'public_key_pem'], array_keys($export));

        $target = getenv('UCP_ORACLE_EXPORT');

        if (is_string($target) && $target !== '') {
            file_put_contents($target, json_encode($export, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR));
        }
    }

    private function publisher(): DefaultOrderWebhookPublisher
    {
        $clock = $this->createMock(ClockInterface::class);
        $clock->method('now')->willReturnCallback(static fn (): \DateTimeImmutable => new \DateTimeImmutable());

        $deliverer = new WebhookDeliverer($this->transport, $this->keys, $clock, static function (int $seconds): void {
        }, static fn (string $host): array => ['93.184.216.34']);

        return new DefaultOrderWebhookPublisher($this->packs, $this->validator, $deliverer, $this->events, $this->enrichers);
    }

    private function config(UcpProtocolVersion $primary = UcpProtocolVersion::V20260825): RuntimeConfig
    {
        return new RuntimeConfig(
            new ProtocolConfig('https://shop.example', $primary, [UcpProtocolVersion::V20260825, UcpProtocolVersion::V20260408]),
            $this->security,
            new TransportConfig([Transport::Rest]),
            webhooks: new WebhookConfig(maxRetries: 3),
            signingKeys: new SigningKeyConfig(defaultKid: 'kid-1'),
        );
    }

    private function pack(UcpProtocolVersion $version, OrderCodec20260825|OrderCodec20260408 $codec): ProtocolPackInterface
    {
        $pack = $this->createMock(ProtocolPackInterface::class);
        $pack->method('version')->willReturn($version);
        $pack->method('wireEncoder')->willReturn($codec);
        $pack->method('mapCapabilityName')->willReturn(UcpCapability::Order->value);
        $pack->method('resolveOperationSchema')->willReturnCallback(
            static fn (string $operation, SchemaDirection $direction): SchemaReference => new SchemaReference('shopping/order.json', $direction, $operation),
        );

        return $pack;
    }
}
