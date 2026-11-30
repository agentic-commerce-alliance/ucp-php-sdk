<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Security;

use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Domain\Security\ManagedSigningKey;
use Ucp\Sdk\Domain\Security\PublicSigningKey;
use Ucp\Sdk\Enum\SignatureAlgorithm;
use Ucp\Sdk\Security\CoveredComponent;
use Ucp\Sdk\Security\HttpMessageSigner;
use Ucp\Sdk\Security\Rfc9421RequestVerifier;
use Ucp\Sdk\Security\SignatureBase;
use Ucp\Sdk\Security\SignatureComponentResolver;
use Ucp\Sdk\Security\SignatureHeaderParser;
use Ucp\Sdk\Service\ClockInterface;

/**
 * Every expected value here is copied from RFC 9421 Appendix B or the draft that defines Web Bot
 * Auth, not produced by this SDK, so a green run means a peer computing the same thing from the
 * published text agrees with us.
 */
final class Rfc9421PublishedVectorsTest extends TestCase
{
    private const P256_PUBLIC_PEM = "-----BEGIN PUBLIC KEY-----\nMFkwEwYHKoZIzj0CAQYIKoZIzj0DAQcDQgAEqIVYZVLCrPZHGHjP17CTW0/+D9Lfw0Ek\njqF7xB4FivAxzic30tMM4GF+hR6Dxh71Z50VGGdldkkDXZCnTNnoXQ==\n-----END PUBLIC KEY-----\n";
    private const ED25519_X = 'JrQLj5P_89iXES9-vFgrIy29clF9CC_oPPsw3c5D0bs';
    private const ED25519_PUBLIC_PEM = "-----BEGIN PUBLIC KEY-----\nMCowBQYDK2VwAyEAJrQLj5P/89iXES9+vFgrIy29clF9CC/oPPsw3c5D0bs=\n-----END PUBLIC KEY-----\n";
    private const ED25519_PRIVATE_PEM = "-----BEGIN PRIVATE KEY-----\nMC4CAQAwBQYDK2VwBCIEIJ+DYvh6SEqVTm50DFtMDoQikTmiCqirVv9mWG9qfSnF\n-----END PRIVATE KEY-----\n";

    private int $now = 1618884473;

    private ClockInterface $clock;

    protected function setUp(): void
    {
        $this->clock = $this->createMock(ClockInterface::class);
        $this->clock->method('now')->willReturnCallback(fn (): \DateTimeImmutable => (new \DateTimeImmutable())->setTimestamp($this->now));
    }

    public function testB24PublishedEcdsaP256ResponseSignatureVerifies(): void
    {
        $base = implode("\n", [
            '"@status": 200',
            '"content-type": application/json',
            '"content-digest": sha-512=:mEWXIS7MaLRuGgxOBdODa3xqM1XdEvxoYhvlCFJ41QJgJc4GTsPp29l5oGX69wWdXymyU0rjJuahq4l5aGgfLQ==:',
            '"content-length": 23',
            '"@signature-params": ("@status" "content-type" "content-digest" "content-length");created=1618884473;keyid="test-key-ecc-p256"',
        ]);
        $signature = base64_decode('wNmSUAhwb5LxtOtOpNa6W5xj067m5hFrj0XQ4fvpaCLx0NKocgPquLgyahnzDnDAUy5eCdlYUEkLIj+32oiasw==', true);

        self::assertIsString($signature);
        self::assertSame(64, strlen($signature));
        self::assertTrue((new HttpMessageSigner())->verify($base, $signature, self::P256_PUBLIC_PEM, SignatureAlgorithm::Es256));
        self::assertFalse((new HttpMessageSigner())->verify($base . ' ', $signature, self::P256_PUBLIC_PEM, SignatureAlgorithm::Es256));
    }

    public function testB24SignatureBaseIsRebuiltFromThePublishedResponse(): void
    {
        $resolver = new SignatureComponentResolver();
        $headers = [
            'content-type' => 'application/json',
            'content-digest' => 'sha-512=:mEWXIS7MaLRuGgxOBdODa3xqM1XdEvxoYhvlCFJ41QJgJc4GTsPp29l5oGX69wWdXymyU0rjJuahq4l5aGgfLQ==:',
            'content-length' => '23',
        ];
        $lines = [];
        foreach (['"@status"', '"content-type"', '"content-digest"', '"content-length"'] as $identifier) {
            $lines[] = [$identifier, $resolver->resolveResponse(200, $headers, null, [], SignatureHeaderParser::parseComponent($identifier))];
        }

        $params = '("@status" "content-type" "content-digest" "content-length");created=1618884473;keyid="test-key-ecc-p256"';

        self::assertSame(
            "\"@status\": 200\n\"content-type\": application/json\n\"content-digest\": sha-512=:mEWXIS7MaLRuGgxOBdODa3xqM1XdEvxoYhvlCFJ41QJgJc4GTsPp29l5oGX69wWdXymyU0rjJuahq4l5aGgfLQ==:\n\"content-length\": 23\n\"@signature-params\": " . $params,
            SignatureBase::render($lines, $params),
        );
    }

    public function testB26PublishedEd25519SignatureIsReproducedByteForByte(): void
    {
        $key = new ManagedSigningKey('test-key-ed25519', SignatureAlgorithm::Ed25519, self::ED25519_PUBLIC_PEM, self::ED25519_PRIVATE_PEM);

        $signature = (new HttpMessageSigner())->sign($this->b26Base(), $key);

        self::assertSame(
            'wqcAqbmYJ2ji2glfAMaRy4gruYYnx2nEFN2HN6jrnDnQCK1u02Gb04v9EDgwUPiu4A0w6vuQv5lIp5WPpBKRCw==',
            base64_encode($signature),
        );
    }

    public function testB26PublishedEd25519RequestVerifiesThroughTheRequestVerifier(): void
    {
        $verifier = new Rfc9421RequestVerifier($this->clock, enforceUcpCoverage: false);

        $result = $verifier->verify($this->b26Request(), [$this->ed25519Key()]);

        self::assertTrue($result->verified);
        self::assertSame('test-key-ed25519', $result->kid);
        self::assertSame('sig-b26', $result->label);
        self::assertSame(1618884473, $result->created);
    }

    public function testB26RequestFailsWhenAnyCoveredHeaderIsAltered(): void
    {
        $request = $this->b26Request(['date' => 'Tue, 20 Apr 2021 02:07:56 GMT']);

        $this->expectException(\Ucp\Sdk\Security\Exception\SignatureInvalidException::class);

        (new Rfc9421RequestVerifier($this->clock, enforceUcpCoverage: false))->verify($request, [$this->ed25519Key()]);
    }

    public function testCoveredComponentKeepsTheParametersAsPublished(): void
    {
        $component = SignatureHeaderParser::parseComponent('"signature-agent";key="agent2"');

        self::assertInstanceOf(CoveredComponent::class, $component);
        self::assertSame('signature-agent', $component->name);
        self::assertSame('"signature-agent";key="agent2"', $component->identifier);
    }

    private function b26Base(): string
    {
        return implode("\n", [
            '"date": Tue, 20 Apr 2021 02:07:55 GMT',
            '"@method": POST',
            '"@path": /foo',
            '"@authority": example.com',
            '"content-type": application/json',
            '"content-length": 18',
            '"@signature-params": ("date" "@method" "@path" "@authority" "content-type" "content-length");created=1618884473;keyid="test-key-ed25519"',
        ]);
    }

    /**
     * @param array<string, string> $override
     */
    private function b26Request(array $override = []): HttpRequest
    {
        return new HttpRequest('POST', 'https://example.com/foo?param=Value&Pet=dog', $override + [
            'date' => 'Tue, 20 Apr 2021 02:07:55 GMT',
            'content-type' => 'application/json',
            'content-length' => '18',
            'signature-input' => 'sig-b26=("date" "@method" "@path" "@authority" "content-type" "content-length");created=1618884473;keyid="test-key-ed25519"',
            'signature' => 'sig-b26=:wqcAqbmYJ2ji2glfAMaRy4gruYYnx2nEFN2HN6jrnDnQCK1u02Gb04v9EDgwUPiu4A0w6vuQv5lIp5WPpBKRCw==:',
        ]);
    }

    private function ed25519Key(): PublicSigningKey
    {
        return PublicSigningKey::fromJwk(['kid' => 'test-key-ed25519', 'kty' => 'OKP', 'crv' => 'Ed25519', 'x' => self::ED25519_X]);
    }
}
