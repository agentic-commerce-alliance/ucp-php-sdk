<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Security;

use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Domain\Security\ManagedSigningKey;
use Ucp\Sdk\Domain\Security\PublicSigningKey;
use Ucp\Sdk\Enum\SignatureAlgorithm;
use Ucp\Sdk\Security\Exception\SignatureInvalidException;
use Ucp\Sdk\Security\HttpMessageSigner;
use Ucp\Sdk\Security\JwkThumbprint;
use Ucp\Sdk\Security\Rfc9421RequestSigner;
use Ucp\Sdk\Security\Rfc9421RequestVerifier;
use Ucp\Sdk\Service\ClockInterface;

/**
 * Appendix A.2 of draft-meunier-web-bot-auth-architecture (Ed25519, the RFC 9421 B.1.4 key). The
 * nonces, signatures and parameter order are the draft's, not ours, so the verifier is run against
 * bytes that another implementation produced.
 */
final class WebBotAuthDraftVectorsTest extends TestCase
{
    private const KEY_ID = 'poqkLGiymh_W0uP6PZFw-dvez3QJT5SolqXBCW38r0U';
    private const X = 'JrQLj5P_89iXES9-vFgrIy29clF9CC_oPPsw3c5D0bs';
    private const NONCE_A21 = 'g0iqFa9e1ffijlyOScDkXpfSmTbYpRNSGPJrQ1It20ahwgzB3jOUcdgLgFxUg7RMtW4V8IILaKKtA+YuSyIgJQ==';
    private const SIGNATURE_A21 = 'FFASViSdcgsyaqqYiCnkHreeZzbNKcTzDvZC5uVlP/dn9IbWj8j0o4wKFTH3rBnUiSUBduwm1Gp5VlIPCp01Ag==';
    private const SIGNATURE_A22 = 'DGiW2ErlQh0hc8wY2FQdbnFd6CEmonyY8nlvECIJFaUSYYNvNvSsGyP99BUGtq51gA4ouXlkUwjnta084bpjCg==';
    private const PRIVATE_PEM = "-----BEGIN PRIVATE KEY-----\nMC4CAQAwBQYDK2VwBCIEIJ+DYvh6SEqVTm50DFtMDoQikTmiCqirVv9mWG9qfSnF\n-----END PRIVATE KEY-----\n";
    private const INPUT_A22 = 'sig2=("@authority" "signature-agent";key="agent2");created=1735689600;keyid="poqkLGiymh_W0uP6PZFw-dvez3QJT5SolqXBCW38r0U";alg="ed25519";expires=4889289600;nonce="XeP72svPKNiGEg3aDE7WJuTpN69H08oMFqC8NLFy1MptpENAT3WZTYwK+MYdsFMlaqHCJGo9ZAhqer1NWY9Epg==";tag="web-bot-auth"';
    private const PUBLIC_PEM = "-----BEGIN PUBLIC KEY-----\nMCowBQYDK2VwAyEAJrQLj5P/89iXES9+vFgrIy29clF9CC/oPPsw3c5D0bs=\n-----END PUBLIC KEY-----\n";

    private Rfc9421RequestVerifier $verifier;

    private PublicSigningKey $key;

    protected function setUp(): void
    {
        $clock = $this->createMock(ClockInterface::class);
        $clock->method('now')->willReturn((new \DateTimeImmutable())->setTimestamp(1_735_689_700));
        // The draft's signatures live until the year 2125, so the maximum lifetime has to allow it.
        $this->verifier = new Rfc9421RequestVerifier($clock, maxLifetimeSeconds: 4_889_289_600 - 1_735_689_600, enforceUcpCoverage: false);
        $this->key = PublicSigningKey::fromJwk(['kid' => self::KEY_ID, 'kty' => 'OKP', 'crv' => 'Ed25519', 'x' => self::X]);
    }

    public function testKeyIdOfTheDraftKeyIsItsRfc7638Thumbprint(): void
    {
        self::assertSame(self::KEY_ID, $this->key->thumbprint);
        self::assertSame(self::KEY_ID, (new JwkThumbprint())->compute($this->key->toJwk()));
    }

    public function testA21SignatureWithoutSignatureAgentVerifies(): void
    {
        $request = new HttpRequest('POST', 'https://example.com/foo?param=Value&Pet=dog', [
            'signature-input' => 'sig1=("@authority");created=1735689600;keyid="' . self::KEY_ID . '";alg="ed25519";expires=4889289600;nonce="' . self::NONCE_A21 . '";tag="web-bot-auth"',
            'signature' => 'sig1=:' . self::SIGNATURE_A21 . ':',
        ]);

        $result = $this->verifier->verify($request, [$this->key]);

        self::assertTrue($result->verified);
        self::assertSame('web-bot-auth', $result->tag);
        self::assertSame(self::NONCE_A21, $result->nonce);
        self::assertSame(1_735_689_600, $result->created);
        self::assertSame(4_889_289_600, $result->expires);
        self::assertSame(SignatureAlgorithm::Ed25519, $result->algorithm);
    }

    /**
     * The draft prints the A.2.2 base with the member value quoted, as RFC 9421 section 2.1.2
     * requires (an sf-string serialises with its quotes). The published signature does not verify
     * over that base: it verifies over the same base with the value *unquoted*. So the draft's
     * example contradicts its own printed base and the RFC, and a conformant verifier must reject
     * it. This test pins that, and the next one proves the signature is genuine over the unquoted
     * form, so the rejection is the vector's fault and not a bug here.
     */
    public function testA22AsPublishedDoesNotVerifyBecauseItsSignatureWasMadeOverAnUnquotedValue(): void
    {
        $request = new HttpRequest('POST', 'https://example.com/foo?param=Value&Pet=dog', [
            'signature-agent' => 'agent2="https://signature-agent.test"',
            'signature-input' => self::INPUT_A22,
            'signature' => 'sig2=:' . self::SIGNATURE_A22 . ':',
        ]);

        $this->expectException(SignatureInvalidException::class);
        $this->expectExceptionMessage('does not verify');

        $this->verifier->verify($request, [$this->key]);
    }

    public function testA22SignatureIsGenuineOverTheUnquotedBaseTheDraftDidNotPrint(): void
    {
        $params = substr(self::INPUT_A22, strlen('sig2='));
        $quoted = "\"@authority\": example.com\n\"signature-agent\";key=\"agent2\": \"https://signature-agent.test\"\n\"@signature-params\": " . $params;
        $unquoted = str_replace('": "https://signature-agent.test"', '": https://signature-agent.test', $quoted);
        $signature = (string) base64_decode(self::SIGNATURE_A22, true);
        $signer = new HttpMessageSigner();

        self::assertNotSame($quoted, $unquoted);
        self::assertFalse($signer->verify($quoted, $signature, self::PUBLIC_PEM, SignatureAlgorithm::Ed25519));
        self::assertTrue($signer->verify($unquoted, $signature, self::PUBLIC_PEM, SignatureAlgorithm::Ed25519));
    }

    public function testDictionaryMemberCoverageVerifiesWhenSignedPerRfc9421(): void
    {
        $clock = $this->createMock(ClockInterface::class);
        $clock->method('now')->willReturn((new \DateTimeImmutable())->setTimestamp(1_735_689_600));
        $managed = new ManagedSigningKey(self::KEY_ID, SignatureAlgorithm::Ed25519, self::PUBLIC_PEM, self::PRIVATE_PEM);
        $unsigned = new HttpRequest('POST', 'https://example.com/foo', ['signature-agent' => 'agent2="https://signature-agent.test"']);
        $headers = (new Rfc9421RequestSigner($clock))->sign($unsigned, $managed, ['"@authority"', '"signature-agent";key="agent2"'], 'sig2', 600, tag: 'web-bot-auth');

        $result = $this->verifier->verify(new HttpRequest($unsigned->method, $unsigned->absoluteUri, $headers + $unsigned->headers), [$this->key]);

        self::assertTrue($result->verified);
    }

    public function testA21FailsWhenTheAuthorityIsChanged(): void
    {
        $request = new HttpRequest('POST', 'https://example.org/foo', [
            'signature-input' => 'sig1=("@authority");created=1735689600;keyid="' . self::KEY_ID . '";alg="ed25519";expires=4889289600;nonce="' . self::NONCE_A21 . '";tag="web-bot-auth"',
            'signature' => 'sig1=:' . self::SIGNATURE_A21 . ':',
        ]);

        $this->expectException(SignatureInvalidException::class);

        $this->verifier->verify($request, [$this->key]);
    }
}
