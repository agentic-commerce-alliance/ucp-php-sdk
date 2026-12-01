<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Kernel;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Config\SecurityConfig;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Domain\Http\HttpResponse;
use Ucp\Sdk\Domain\Http\TransportResponse;
use Ucp\Sdk\Domain\Profile\PlatformProfile;
use Ucp\Sdk\Domain\Security\AgentKeyDirectory;
use Ucp\Sdk\Domain\Security\SignatureVerificationResult;
use Ucp\Sdk\Enum\SignaturePolicy;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Kernel\Pipeline\SignatureVerificationStage;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Service\AgentKeyDirectoryFetcherInterface;
use Ucp\Sdk\Service\ClockInterface;
use Ucp\Sdk\Service\DiagnosticLoggerInterface;

#[CoversClass(SignatureVerificationStage::class)]
final class SignatureVerificationStageTest extends TestCase
{
    private AgentKeyDirectoryFetcherInterface&MockObject $fetcher;

    private DiagnosticLoggerInterface&MockObject $logger;

    private SignaturePolicy $policy = SignaturePolicy::Log;

    private ?PlatformProfile $profile = null;

    /**
     * @var array<string, string>
     */
    private array $headers = [];

    protected function setUp(): void
    {
        $this->fetcher = $this->createMock(AgentKeyDirectoryFetcherInterface::class);
        $this->logger = $this->createMock(DiagnosticLoggerInterface::class);
        $this->headers = [
            'Signature-Input' => 'sig1=("@method" "@authority" "@path" "signature-agent";key="sig1");created=1735689600;keyid="k1";alg="ecdsa-p256-sha256";tag="web-bot-auth"',
            'Signature' => 'sig1=:AAAA:',
        ];
    }

    #[Test]
    public function theMemberKeyedBySignatureLabelIsFetchedNotTheFirst(): void
    {
        $this->headers['Signature-Agent'] = 'other="https://elsewhere.example/jwks.json", sig1="https://agent.example/jwks.json";type=jwks_uri';
        $this->fetcher->expects(self::once())->method('fetch')->with('https://agent.example/jwks.json')->willReturn(new AgentKeyDirectory('https://agent.example/jwks.json'));

        $this->verify();
    }

    #[Test]
    public function theMemberNamedByTheCoveredKeyParameterWins(): void
    {
        // draft-meunier-web-bot-auth-architecture A.2.2 labels the signature sig2 and covers the member agent2.
        $this->headers = [
            'Signature-Agent' => 'sig2="https://elsewhere.example/jwks.json", agent2="https://signature-agent.test"',
            'Signature-Input' => 'sig2=("@authority" "signature-agent";key="agent2");created=1735689600;keyid="k1";alg="ed25519";tag="web-bot-auth"',
            'Signature' => 'sig2=:AAAA:',
        ];
        $this->fetcher->expects(self::once())->method('fetch')->with('https://signature-agent.test')->willReturn(new AgentKeyDirectory('https://signature-agent.test'));

        $this->verify();
    }

    #[Test]
    public function aCoveredSignatureAgentWithoutKeyFallsBackToTheLabel(): void
    {
        $this->headers['Signature-Agent'] = 'other="https://elsewhere.example/jwks.json", sig1="https://agent.example/jwks.json"';
        $this->headers['Signature-Input'] = 'sig1=("@method" "signature-agent");created=1735689600;keyid="k1";alg="ecdsa-p256-sha256";tag="web-bot-auth"';
        $this->fetcher->expects(self::once())->method('fetch')->with('https://agent.example/jwks.json')->willReturn(new AgentKeyDirectory('https://agent.example/jwks.json'));

        $this->verify();
    }

    #[Test]
    public function aMemberPointingAtTheFetchedProfileReusesItsKeys(): void
    {
        $this->headers['Signature-Agent'] = 'sig1="https://agent.example/profile.json"';
        $this->profile = new PlatformProfile('https://agent.example/profile.json', '2026-08-25');
        $this->fetcher->expects(self::never())->method('fetch');

        $this->verify();
    }

    #[Test]
    public function noMemberForAnySignatureFetchesNothing(): void
    {
        $this->headers['Signature-Agent'] = 'other="https://elsewhere.example/jwks.json"';
        $this->fetcher->expects(self::never())->method('fetch');

        $result = $this->verify();

        self::assertFalse($result->verified);
    }

    #[Test]
    public function anUnreachableKeyDirectoryIsLoggedAndPassesUnderLog(): void
    {
        $this->headers['Signature-Agent'] = 'sig1="https://agent.example/jwks.json"';
        $this->fetcher->method('fetch')->willThrowException(new UcpProtocolException(ProtocolErrorCode::ProfileUnreachable, 'The profile server answered with HTTP 503.'));
        $this->logger->expects(self::once())->method('log')->with('warning', self::anything(), self::callback(static fn (array $fields): bool => $fields['error_code'] === 'profile_unreachable' && $fields['keyid'] === 'k1'));

        $result = $this->verify();

        self::assertFalse($result->verified);
        self::assertSame('profile_unreachable', $result->failureCode);
    }

    #[Test]
    public function aMalformedSignatureAgentIsLoggedAndPassesUnderLog(): void
    {
        $this->headers['Signature-Agent'] = 'sig1=https://agent.example/jwks.json';
        $this->fetcher->expects(self::never())->method('fetch');

        $result = $this->verify();

        self::assertFalse($result->verified);
        self::assertSame('signature_invalid', $result->failureCode);
    }

    #[Test]
    public function anUnreachableKeyDirectoryIsAnErrorUnderStrict(): void
    {
        $this->policy = SignaturePolicy::Strict;
        $this->headers['Signature-Agent'] = 'sig1="https://agent.example/jwks.json"';
        $this->fetcher->method('fetch')->willThrowException(new UcpProtocolException(ProtocolErrorCode::ProfileUnreachable));

        $this->expectException(UcpProtocolException::class);

        $this->verify();
    }

    private function verify(): SignatureVerificationResult
    {
        $clock = $this->createMock(ClockInterface::class);
        $clock->method('now')->willReturn((new \DateTimeImmutable())->setTimestamp(1_735_689_700));
        $config = RuntimeConfig::builder('https://shop.example')->withSecurity(new SecurityConfig($this->policy))->build();
        $request = new HttpRequest('POST', 'https://shop.example/ucp/carts', $this->headers, [], '{}');
        $context = new RequestContext(Transport::Rest, $request, $config, 'req-1');
        $context = $this->profile === null ? $context : $context->withAttribute(RequestContext::ATTR_PLATFORM_PROFILE, $this->profile);
        $seen = null;

        (new SignatureVerificationStage($clock, $this->logger, keyDirectoryFetcher: $this->fetcher))->process(
            $context,
            static function (RequestContext $context) use (&$seen): TransportResponse {
                $seen = $context->attribute(RequestContext::ATTR_SIGNATURE_RESULT);

                return new TransportResponse(Transport::Rest, new HttpResponse(200));
            },
        );
        self::assertInstanceOf(SignatureVerificationResult::class, $seen);

        return $seen;
    }
}
