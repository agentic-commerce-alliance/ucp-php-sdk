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
use Ucp\Sdk\Domain\Security\ManagedSigningKey;
use Ucp\Sdk\Domain\Security\PublicSigningKey;
use Ucp\Sdk\Domain\Security\SignatureVerificationResult;
use Ucp\Sdk\Enum\SignatureAlgorithm;
use Ucp\Sdk\Enum\SignaturePolicy;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Kernel\Pipeline\SignatureVerificationStage;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Security\DefaultSigningKeyManager;
use Ucp\Sdk\Security\Exception\KeyNotFoundException;
use Ucp\Sdk\Security\Rfc9421RequestSigner;
use Ucp\Sdk\Service\AgentKeyDirectoryFetcherInterface;
use Ucp\Sdk\Service\ClockInterface;
use Ucp\Sdk\Service\DiagnosticLoggerInterface;

/**
 * The request identity is the `UCP-Agent` profile, so its `keys[]` are the only keys a signature is
 * verified against; a `Signature-Agent` member is an ordinary covered component (UCP overview,
 * Identity Resolution Algorithm).
 *
 * The foreign key is the Ed25519 key of RFC 9421 B.1.4, whose RFC 7638 thumbprint the
 * web-bot-auth architecture draft (appendix A.2) publishes as its keyid. The signature shape is
 * pinned against published vectors in `WebBotAuthDraftVectorsTest` and `Rfc9421PublishedVectorsTest`;
 * the question here is only which key source a signature is resolved through.
 */
#[CoversClass(SignatureVerificationStage::class)]
final class SignatureVerificationStageTest extends TestCase
{
    private const PROFILE_URI = 'https://platform.example/.well-known/ucp';
    private const FOREIGN_DIRECTORY = 'https://attacker.example/jwks.json';
    private const FOREIGN_THUMBPRINT = 'poqkLGiymh_W0uP6PZFw-dvez3QJT5SolqXBCW38r0U';
    private const FOREIGN_PRIVATE_PEM = "-----BEGIN PRIVATE KEY-----\nMC4CAQAwBQYDK2VwBCIEIJ+DYvh6SEqVTm50DFtMDoQikTmiCqirVv9mWG9qfSnF\n-----END PRIVATE KEY-----\n";
    private const FOREIGN_PUBLIC_PEM = "-----BEGIN PUBLIC KEY-----\nMCowBQYDK2VwAyEAJrQLj5P/89iXES9+vFgrIy29clF9CC/oPPsw3c5D0bs=\n-----END PUBLIC KEY-----\n";
    private const FOREIGN_X = 'JrQLj5P_89iXES9-vFgrIy29clF9CC_oPPsw3c5D0bs';

    private AgentKeyDirectoryFetcherInterface&MockObject $fetcher;

    private DiagnosticLoggerInterface&MockObject $logger;

    private ClockInterface&MockObject $clock;

    private SignaturePolicy $policy = SignaturePolicy::Strict;

    private ManagedSigningKey $foreignKey;

    private ManagedSigningKey $platformKey;

    /**
     * @var list<PublicSigningKey>
     */
    private array $profileKeys = [];

    protected function setUp(): void
    {
        $this->fetcher = $this->createMock(AgentKeyDirectoryFetcherInterface::class);
        // The stage never fetches a Signature-Agent key directory, whatever the request carries.
        $this->fetcher->expects(self::never())->method('fetch');
        $this->logger = $this->createMock(DiagnosticLoggerInterface::class);
        $this->clock = $this->createMock(ClockInterface::class);
        $this->clock->method('now')->willReturn((new \DateTimeImmutable())->setTimestamp(1_735_689_700));
        $this->foreignKey = new ManagedSigningKey(self::FOREIGN_THUMBPRINT, SignatureAlgorithm::Ed25519, self::FOREIGN_PUBLIC_PEM, self::FOREIGN_PRIVATE_PEM);
        $this->platformKey = (new DefaultSigningKeyManager())->generate('platform-1');
        $this->profileKeys = [(new DefaultSigningKeyManager())->toPublicKey($this->platformKey)];
    }

    #[Test]
    public function anUntaggedSignatureWithAForeignSignatureAgentIsRejectedUnderStrict(): void
    {
        $request = $this->signed($this->foreignKey, ['Signature-Agent' => 'sig1="' . self::FOREIGN_DIRECTORY . '"']);

        $this->expectException(KeyNotFoundException::class);

        $this->verify($request);
    }

    #[Test]
    public function aWebBotAuthSignatureKeyedOnlyInAForeignSignatureAgentDirectoryIsRejectedUnderStrict(): void
    {
        $request = $this->signed($this->foreignKey, ['Signature-Agent' => 'sig1="' . self::FOREIGN_DIRECTORY . '";type=jwks_uri'], 'web-bot-auth');

        $this->expectException(KeyNotFoundException::class);

        $this->verify($request);
    }

    #[Test]
    public function aForeignSignatureAgentKeyLeavesTheRequestUnverifiedUnderLog(): void
    {
        $this->policy = SignaturePolicy::Log;
        $request = $this->signed($this->foreignKey, ['Signature-Agent' => 'sig1="' . self::FOREIGN_DIRECTORY . '"'], 'web-bot-auth');
        $this->logger->expects(self::once())->method('log')->with('warning', self::anything(), self::callback(static fn (array $fields): bool => $fields['error_code'] === 'key_not_found' && $fields['profile_uri'] === self::PROFILE_URI));

        $result = $this->verify($request);

        self::assertFalse($result->verified);
        self::assertSame('key_not_found', $result->failureCode);
    }

    #[Test]
    public function aWebBotAuthSignatureWhoseSignatureAgentIsTheProfileVerifiesAgainstTheProfileKeys(): void
    {
        $this->profileKeys = [PublicSigningKey::fromJwk(['kid' => self::FOREIGN_THUMBPRINT, 'kty' => 'OKP', 'crv' => 'Ed25519', 'x' => self::FOREIGN_X])];
        $request = $this->signed($this->foreignKey, ['Signature-Agent' => 'sig1="' . self::PROFILE_URI . '";type=jwks_uri'], 'web-bot-auth');

        $result = $this->verify($request);

        self::assertTrue($result->verified);
        self::assertSame(self::FOREIGN_THUMBPRINT, $result->kid);
    }

    #[Test]
    public function aSignatureByTheProfileKeyVerifiesWhateverSignatureAgentItCovers(): void
    {
        $request = $this->signed($this->platformKey, ['Signature-Agent' => 'sig1="' . self::FOREIGN_DIRECTORY . '"']);

        $result = $this->verify($request);

        self::assertTrue($result->verified);
        self::assertSame('platform-1', $result->kid);
    }

    #[Test]
    public function withoutAPlatformProfileNoKeyVerifiesUnderStrict(): void
    {
        $request = $this->signed($this->platformKey, []);

        $this->expectException(KeyNotFoundException::class);

        $this->verify($request, withProfile: false);
    }

    /**
     * @param array<string, string> $headers
     */
    private function signed(ManagedSigningKey $key, array $headers, ?string $tag = null): HttpRequest
    {
        $request = new HttpRequest('POST', 'https://shop.example/ucp/carts', [
            'Content-Type' => 'application/json',
            'UCP-Agent' => 'profile="' . self::PROFILE_URI . '"',
            'Idempotency-Key' => 'idem-1',
        ] + $headers, [], '{}');
        $signature = (new Rfc9421RequestSigner($this->clock))->sign($request, $key, expiresIn: $tag === null ? null : 300, tag: $tag);

        return new HttpRequest('POST', $request->absoluteUri, $request->headers + $signature, [], '{}');
    }

    private function verify(HttpRequest $request, bool $withProfile = true): SignatureVerificationResult
    {
        $config = RuntimeConfig::builder('https://shop.example')->withSecurity(new SecurityConfig($this->policy))->build();
        $context = new RequestContext(Transport::Rest, $request, $config, 'req-1');
        if ($withProfile) {
            $context = $context->withAttribute(RequestContext::ATTR_PLATFORM_PROFILE, new PlatformProfile(self::PROFILE_URI, '2026-08-25', keys: new AgentKeyDirectory(self::PROFILE_URI, $this->profileKeys)));
        }
        $seen = null;

        (new SignatureVerificationStage($this->clock, $this->logger, keyDirectoryFetcher: $this->fetcher))->process(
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
