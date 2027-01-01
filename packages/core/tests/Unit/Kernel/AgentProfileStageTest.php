<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Kernel;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Domain\Http\HttpResponse;
use Ucp\Sdk\Domain\Http\TransportResponse;
use Ucp\Sdk\Domain\Profile\PlatformProfile;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Kernel\Pipeline\AgentProfileStage;
use Ucp\Sdk\Kernel\Pipeline\PlatformVersionGuard;
use Ucp\Sdk\Kernel\Pipeline\StageOrder;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Protocol\ProfileWireCodecInterface;
use Ucp\Sdk\Protocol\ProtocolPackInterface;
use Ucp\Sdk\Service\AgentProfileFetcherInterface;
use Ucp\Sdk\Service\EventDispatcherInterface;

#[CoversClass(AgentProfileStage::class)]
#[CoversClass(StageOrder::class)]
final class AgentProfileStageTest extends TestCase
{
    /** @var AgentProfileFetcherInterface&MockObject */
    private AgentProfileFetcherInterface $fetcher;

    private ProfileWireCodecInterface $codec;

    private AgentProfileStage $stage;

    private RequestContext $context;

    protected function setUp(): void
    {
        $this->fetcher = $this->createMock(AgentProfileFetcherInterface::class);
        $this->codec = $this->createMock(ProfileWireCodecInterface::class);

        $pack = $this->createMock(ProtocolPackInterface::class);
        $pack->method('version')->willReturn(UcpProtocolVersion::V20260825);
        $pack->method('profileCodec')->willReturn($this->codec);

        $this->stage = new AgentProfileStage($this->fetcher, new PlatformVersionGuard($this->createMock(EventDispatcherInterface::class)));
        $this->context = $this->contextWith('profile="https://agent.example/profile.json"', $pack);
    }

    #[Test]
    public function itRunsAfterTheProtocolVersionIsBound(): void
    {
        self::assertSame(StageOrder::AGENT_PROFILE, $this->stage->order());
        self::assertGreaterThan(StageOrder::PROTOCOL_VERSION, $this->stage->order());
    }

    #[Test]
    public function itFetchesTheDeclaredProfileWithThePacksCodecAndPassesItOn(): void
    {
        $profile = new PlatformProfile('https://agent.example/profile.json', '2026-08-25');
        $this->fetcher->expects(self::once())->method('fetch')->with('https://agent.example/profile.json', $this->context->config, $this->codec)->willReturn($profile);

        $seen = null;
        $this->stage->process($this->context, function (RequestContext $context) use (&$seen): TransportResponse {
            $seen = $context->attribute(RequestContext::ATTR_PLATFORM_PROFILE);

            return new TransportResponse(Transport::Rest, new HttpResponse(200));
        });

        self::assertSame($profile, $seen);
    }

    #[Test]
    #[DataProvider('headersWithAProfile')]
    public function itFindsTheProfileMemberAmongOthers(string $header): void
    {
        $this->fetcher->expects(self::once())->method('fetch')->with('https://agent.example/profile.json')->willReturn(new PlatformProfile('https://agent.example/profile.json', '2026-08-25'));

        $this->stage->process($this->contextWith($header, $this->context->requirePack()), static fn (): TransportResponse => new TransportResponse(Transport::Rest, new HttpResponse(200)));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function headersWithAProfile(): iterable
    {
        yield 'alone' => ['profile="https://agent.example/profile.json"'];
        yield 'after another member' => ['agent="demo/1.0", profile="https://agent.example/profile.json"'];
        yield 'before another member' => ['profile="https://agent.example/profile.json", agent="demo/1.0"'];
        yield 'with spaces around the equals sign' => ['profile = "https://agent.example/profile.json"'];
    }

    #[Test]
    #[DataProvider('unusableHeaders')]
    public function aMissingOrUnusableHeaderIsAnInvalidProfileUrl(?string $header): void
    {
        $this->fetcher->expects(self::never())->method('fetch');

        try {
            $this->stage->process($this->contextWith($header, $this->context->requirePack()), static fn (): TransportResponse => new TransportResponse(Transport::Rest, new HttpResponse(200)));
            self::fail('Expected a protocol exception.');
        } catch (UcpProtocolException $exception) {
            self::assertSame(ProtocolErrorCode::InvalidProfileUrl, $exception->errorCode);
        }
    }

    /**
     * @return iterable<string, array{?string}>
     */
    public static function unusableHeaders(): iterable
    {
        yield 'no header' => [null];
        yield 'blank header' => ['   '];
        yield 'no profile member' => ['agent="demo/1.0"'];
        yield 'empty profile' => ['profile=""'];
        yield 'unquoted profile' => ['profile=https://agent.example/profile.json'];
    }

    #[Test]
    public function withoutTheHeaderItUsesTheProfileUrlTheTransportCarried(): void
    {
        $this->fetcher->expects(self::once())->method('fetch')->with('https://agent.example/mcp-profile.json')->willReturn(new PlatformProfile('https://agent.example/mcp-profile.json', '2026-08-25'));
        $context = $this->contextWith(null, $this->context->requirePack())->withAttribute(RequestContext::ATTR_AGENT_PROFILE_URI, 'https://agent.example/mcp-profile.json');

        $this->stage->process($context, static fn (): TransportResponse => new TransportResponse(Transport::Mcp, new HttpResponse(200)));
    }

    #[Test]
    public function theHeaderWinsOverTheProfileUrlTheTransportCarried(): void
    {
        $this->fetcher->expects(self::once())->method('fetch')->with('https://agent.example/profile.json')->willReturn(new PlatformProfile('https://agent.example/profile.json', '2026-08-25'));
        $context = $this->context->withAttribute(RequestContext::ATTR_AGENT_PROFILE_URI, 'https://agent.example/mcp-profile.json');

        $this->stage->process($context, static fn (): TransportResponse => new TransportResponse(Transport::Mcp, new HttpResponse(200)));
    }

    #[Test]
    public function aProfileDeclaringAnotherVersionThanTheRouteServesIsRefused(): void
    {
        $this->fetcher->method('fetch')->willReturn(new PlatformProfile('https://agent.example/profile.json', '2026-04-08'));

        try {
            $this->stage->process($this->context, static fn (): TransportResponse => new TransportResponse(Transport::Rest, new HttpResponse(200)));
            self::fail('Expected a protocol exception.');
        } catch (UcpProtocolException $exception) {
            self::assertSame(ProtocolErrorCode::VersionUnsupported, $exception->errorCode);
        }
    }

    #[Test]
    public function fetchFailuresPropagateWithTheirOwnCode(): void
    {
        $this->fetcher->method('fetch')->willThrowException(new UcpProtocolException(ProtocolErrorCode::ProfileUnreachable));

        try {
            $this->stage->process($this->context, static fn (): TransportResponse => new TransportResponse(Transport::Rest, new HttpResponse(200)));
            self::fail('Expected a protocol exception.');
        } catch (UcpProtocolException $exception) {
            self::assertSame(ProtocolErrorCode::ProfileUnreachable, $exception->errorCode);
        }
    }

    private function contextWith(?string $header, ProtocolPackInterface $pack): RequestContext
    {
        return new RequestContext(
            Transport::Rest,
            new HttpRequest('POST', 'https://shop.example/ucp/checkout-sessions', $header !== null ? ['UCP-Agent' => $header] : []),
            RuntimeConfig::builder('https://shop.example')->build(),
            'req-1',
            null,
            $pack,
        );
    }
}
