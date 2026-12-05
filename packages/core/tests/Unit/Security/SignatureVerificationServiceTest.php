<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Security;

use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Config\SecurityConfig;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Domain\Security\AgentKeyDirectory;
use Ucp\Sdk\Domain\Security\ManagedSigningKey;
use Ucp\Sdk\Domain\Security\PublicSigningKey;
use Ucp\Sdk\Enum\SignaturePolicy;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Repository\SignatureNonceRepositoryInterface;
use Ucp\Sdk\Security\DefaultSigningKeyManager;
use Ucp\Sdk\Security\Exception\MissingSignatureException;
use Ucp\Sdk\Security\Exception\SignatureNonceReplayedException;
use Ucp\Sdk\Security\Rfc9421RequestSigner;
use Ucp\Sdk\Security\Rfc9421RequestVerifier;
use Ucp\Sdk\Security\SignatureVerificationService;
use Ucp\Sdk\Service\ClockInterface;
use Ucp\Sdk\Service\DiagnosticLoggerInterface;

final class SignatureVerificationServiceTest extends TestCase
{
    private const NOW = 1_700_000_000;

    private SignaturePolicy $policy = SignaturePolicy::Strict;

    private int $maxLifetime = 300;

    private ?string $tenantId = null;

    private ManagedSigningKey $private;

    private PublicSigningKey $public;

    private ClockInterface $clock;

    private DiagnosticLoggerInterface&MockObject $logger;

    private SignatureNonceRepositoryInterface&MockObject $nonces;

    protected function setUp(): void
    {
        $manager = new DefaultSigningKeyManager();
        $this->private = $manager->generate('agent-key');
        $this->public = $manager->toPublicKey($this->private);
        $this->clock = $this->createMock(ClockInterface::class);
        $this->clock->method('now')->willReturn((new \DateTimeImmutable())->setTimestamp(self::NOW));
        $this->logger = $this->createMock(DiagnosticLoggerInterface::class);
        $this->nonces = $this->createMock(SignatureNonceRepositoryInterface::class);
    }

    public function testOffDoesNotLookAtTheSignature(): void
    {
        $this->policy = SignaturePolicy::Off;

        $result = $this->service()->verify(new HttpRequest('GET', 'https://shop.test/x'), []);

        self::assertFalse($result->verified);
        self::assertSame('Signature verification is disabled.', $result->failureReason);
    }

    public function testStrictAcceptsAValidSignature(): void
    {
        $result = $this->service()->verify($this->signed(), [$this->public], keyUri: 'https://agent.test/p');

        self::assertTrue($result->verified);
        self::assertFalse($result->replayChecked);
    }

    public function testStrictRaisesTheTypedException(): void
    {
        $this->expectException(MissingSignatureException::class);

        $this->service()->verify(new HttpRequest('GET', 'https://shop.test/x'), [$this->public]);
    }

    public function testLogWritesAStructuredWarningAndLetsTheRequestThrough(): void
    {
        $this->policy = SignaturePolicy::Log;
        $this->logger->expects(self::once())->method('log')->with(
            'warning',
            'UCP request signature verification failed.',
            [
                'error_code' => 'signature_invalid',
                'reason' => 'Signature "sig1" does not verify against key "agent-key".',
                'keyid' => 'agent-key',
                'profile_uri' => 'https://agent.test/p',
                'request_id' => 'req-1',
            ],
        );
        $request = $this->signed();
        $tampered = new HttpRequest($request->method, 'https://shop.test/other', $request->headers);

        $result = $this->service()->verify($tampered, [$this->public], keyUri: 'https://agent.test/p', requestId: 'req-1');

        self::assertFalse($result->verified);
        self::assertSame('agent-key', $result->kid);
        self::assertSame('signature_invalid', $result->failureCode);
    }

    public function testLogLetsTheRequestThroughWhenItsKeysCannotBeResolved(): void
    {
        $this->policy = SignaturePolicy::Log;
        $this->logger->expects(self::once())->method('log')->with('warning', self::anything(), self::callback(
            static fn (array $context): bool => $context['error_code'] === 'profile_unreachable' && $context['keyid'] === 'agent-key' && $context['profile_uri'] === null,
        ));

        $result = $this->service()->verifyResolving(
            $this->signed(),
            static fn (): AgentKeyDirectory => throw new UcpProtocolException(ProtocolErrorCode::ProfileUnreachable, 'The profile server answered with HTTP 503.'),
            'req-1',
        );

        self::assertFalse($result->verified);
        self::assertSame('profile_unreachable', $result->failureCode);
        self::assertSame('The profile server answered with HTTP 503.', $result->failureReason);
    }

    public function testStrictRaisesAKeyResolutionFailure(): void
    {
        $this->expectException(UcpProtocolException::class);

        $this->service()->verifyResolving(
            $this->signed(),
            static fn (): AgentKeyDirectory => throw new UcpProtocolException(ProtocolErrorCode::ProfileUnreachable),
        );
    }

    public function testResolvedKeysAndTheirUriVerify(): void
    {
        $result = $this->service()->verifyResolving(
            $this->signed(),
            fn (): AgentKeyDirectory => new AgentKeyDirectory('https://agent.test/jwks.json', [$this->public]),
        );

        self::assertTrue($result->verified);
        self::assertSame('https://agent.test/jwks.json', $result->keyUri);
    }

    public function testLogForASignatureThatNamesNoKeyHasNoKeyId(): void
    {
        $this->policy = SignaturePolicy::Log;
        $this->logger->expects(self::once())->method('log')->with('warning', self::anything(), self::callback(
            static fn (array $context): bool => $context['keyid'] === null,
        ));
        $request = new HttpRequest('GET', 'https://shop.test/x', [
            'Signature-Input' => 'sig1=("@method");created=1',
            'Signature' => 'sig1=:AAAA:',
        ]);

        $result = $this->service()->verify($request, [$this->public]);

        self::assertFalse($result->verified);
        self::assertNull($result->kid);
    }

    public function testLogForARequestWithoutSignatureHeadersHasNoKeyId(): void
    {
        $this->policy = SignaturePolicy::Log;
        $this->logger->expects(self::once())->method('log')->with('warning', self::anything(), self::callback(
            static fn (array $context): bool => $context['keyid'] === null && $context['error_code'] === 'signature_missing',
        ));

        $result = $this->service()->verify(new HttpRequest('GET', 'https://shop.test/x'), []);

        self::assertNull($result->kid);
    }

    public function testNonceIsConsumedWhenTheSignatureCarriesOne(): void
    {
        $this->nonces->expects(self::once())->method('consume')->with(
            'https://agent.test/p',
            'agent-key',
            'n-1',
            self::callback(static fn (\DateTimeImmutable $at): bool => $at->getTimestamp() === self::NOW + 100 + 60),
        )->willReturn(true);

        $result = $this->service()->verify($this->signed(expiresIn: 100, nonce: 'n-1'), [$this->public], keyUri: 'https://agent.test/p');

        self::assertTrue($result->verified);
        self::assertTrue($result->replayChecked);
        self::assertSame('n-1', $result->nonce);
    }

    public function testNonceWithoutExpiresLivesForCreatedPlusMaxLifetimePlusSkew(): void
    {
        $this->maxLifetime = 120;
        $this->nonces->expects(self::once())->method('consume')->with(
            '',
            'agent-key',
            'n-2',
            self::callback(static fn (\DateTimeImmutable $at): bool => $at->getTimestamp() === self::NOW + 120 + 60),
        )->willReturn(true);

        $this->service()->verify($this->signed(nonce: 'n-2'), [$this->public]);
    }

    public function testNonceIsRememberedForTheTenantTheServiceVerifiesFor(): void
    {
        $this->tenantId = 'tenant-a';
        $this->nonces->expects(self::once())->method('consume')
            ->with('', 'agent-key', 'n-5', self::anything(), 'tenant-a')
            ->willReturn(true);

        $this->service()->verify($this->signed(nonce: 'n-5'), [$this->public]);
    }

    public function testNoNonceMeansNothingIsConsumed(): void
    {
        $this->nonces->expects(self::never())->method('consume');

        $result = $this->service()->verify($this->signed(), [$this->public]);

        self::assertTrue($result->verified);
        self::assertFalse($result->replayChecked);
    }

    public function testReplayedNonceIsRejectedUnderStrict(): void
    {
        $this->nonces->method('consume')->willReturn(false);

        $this->expectException(SignatureNonceReplayedException::class);
        $this->expectExceptionMessage('already used');

        $this->service()->verify($this->signed(nonce: 'n-3'), [$this->public]);
    }

    public function testReplayedNonceIsOnlyLoggedUnderLog(): void
    {
        $this->policy = SignaturePolicy::Log;
        $this->nonces->method('consume')->willReturn(false);
        $this->logger->expects(self::once())->method('log');

        $result = $this->service()->verify($this->signed(nonce: 'n-3'), [$this->public]);

        self::assertFalse($result->verified);
        self::assertSame('rate_limited', $result->failureCode);
    }

    public function testWithoutANonceStoreANonceIsNotRemembered(): void
    {
        $service = new SignatureVerificationService(
            new Rfc9421RequestVerifier($this->clock),
            new SecurityConfig($this->policy),
            $this->clock,
            $this->logger,
        );

        $result = $service->verify($this->signed(nonce: 'n-4'), [$this->public]);

        self::assertTrue($result->verified);
        self::assertFalse($result->replayChecked);
    }

    private function service(): SignatureVerificationService
    {
        return new SignatureVerificationService(
            new Rfc9421RequestVerifier($this->clock, $this->maxLifetime),
            new SecurityConfig($this->policy, signatureMaxLifetimeSeconds: $this->maxLifetime),
            $this->clock,
            $this->logger,
            $this->nonces,
            tenantId: $this->tenantId,
        );
    }

    /**
     * @param positive-int|null $expiresIn
     */
    private function signed(?int $expiresIn = null, ?string $nonce = null): HttpRequest
    {
        $request = new HttpRequest('GET', 'https://shop.test/x');

        return new HttpRequest($request->method, $request->absoluteUri, (new Rfc9421RequestSigner($this->clock))->sign($request, $this->private, expiresIn: $expiresIn, nonce: $nonce));
    }
}
