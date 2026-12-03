<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Security;

use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Domain\Security\ManagedSigningKey;
use Ucp\Sdk\Domain\Security\PublicSigningKey;
use Ucp\Sdk\Enum\SignatureAlgorithm;
use Ucp\Sdk\Security\DefaultSigningKeyManager;
use Ucp\Sdk\Security\Exception\DigestMismatchException;
use Ucp\Sdk\Security\Exception\KeyNotFoundException;
use Ucp\Sdk\Security\Exception\MissingSignatureException;
use Ucp\Sdk\Security\Exception\SignatureInvalidException;
use Ucp\Sdk\Security\Exception\UnsupportedAlgorithmException;
use Ucp\Sdk\Security\HttpMessageSigner;
use Ucp\Sdk\Security\Rfc9421RequestSigner;
use Ucp\Sdk\Security\Rfc9421RequestVerifier;
use Ucp\Sdk\Security\SignatureBase;
use Ucp\Sdk\Security\SignatureComponentResolver;
use Ucp\Sdk\Security\SignatureHeaderParser;
use Ucp\Sdk\Service\ClockInterface;

/**
 * Behaviour of the verification algorithm: what is accepted, and the typed reason for each
 * rejection. Requests are signed with this SDK's own signer, so these tests say nothing about
 * what a foreign peer can verify -- that is covered by Rfc9421PublishedVectorsTest,
 * WebBotAuthDraftVectorsTest and EcdsaRawSignatureFixturesTest.
 */
final class Rfc9421RequestVerifierTest extends TestCase
{
    private const NOW = 1_700_000_000;

    private int $now = self::NOW;

    private ManagedSigningKey $private;

    private PublicSigningKey $public;

    private Rfc9421RequestVerifier $verifier;

    protected function setUp(): void
    {
        $clock = $this->createMock(ClockInterface::class);
        $clock->method('now')->willReturnCallback(fn (): \DateTimeImmutable => (new \DateTimeImmutable())->setTimestamp($this->now));

        $manager = new DefaultSigningKeyManager();
        $this->private = $manager->generate('agent-key');
        $this->public = $manager->toPublicKey($this->private);
        $this->verifier = new Rfc9421RequestVerifier($clock);
    }

    public function testDefaultSignedGetRequestIsAccepted(): void
    {
        $result = $this->verifier->verify($this->signedRequest('GET', 'https://shop.test/ucp/v1/catalog?q=a'), [$this->public]);

        self::assertTrue($result->verified);
        self::assertSame('agent-key', $result->kid);
        self::assertSame(SignatureAlgorithm::Es256, $result->algorithm);
        self::assertSame('sig1', $result->label);
        self::assertSame(self::NOW, $result->created);
        self::assertNull($result->expires);
        self::assertNull($result->tag);
        self::assertFalse($result->contentDigestVerified);
    }

    public function testPostWithBodyHasItsDigestVerified(): void
    {
        $request = $this->signedRequest('POST', 'https://shop.test/ucp/v1/checkouts', ['content-type' => 'application/json'], '{"a":1}');

        $result = $this->verifier->verify($request, [$this->public], keyUri: 'https://agent.test/.well-known/ucp');

        self::assertTrue($result->contentDigestVerified);
        self::assertSame('https://agent.test/.well-known/ucp', $result->keyUri);
    }

    public function testHeaderNamesAreMatchedCaseInsensitively(): void
    {
        $request = $this->signedRequest('GET', 'https://shop.test/x');
        $mixed = new HttpRequest($request->method, $request->absoluteUri, [
            'Signature-Input' => $request->headers['signature-input'],
            'SIGNATURE' => $request->headers['signature'],
        ]);

        self::assertTrue($this->verifier->verify($mixed, [$this->public])->verified);
    }

    public function testRequestWithoutSignatureHeadersIsMissingASignature(): void
    {
        $this->expectException(MissingSignatureException::class);

        $this->verifier->verify(new HttpRequest('GET', 'https://shop.test/x'), [$this->public]);
    }

    public function testSignatureInputWithoutASignatureMemberIsMissingASignature(): void
    {
        $request = $this->signedRequest('GET', 'https://shop.test/x');
        $request = $this->withHeaders($request, ['signature' => 'other=:AAAA:']);

        $this->expectException(MissingSignatureException::class);
        $this->expectExceptionMessage('"sig1" but the Signature header has no such member');

        $this->verifier->verify($request, [$this->public]);
    }

    public function testSignatureInputWithoutASignatureHeaderIsMissingASignature(): void
    {
        $request = $this->signedRequest('GET', 'https://shop.test/x');
        $request = new HttpRequest($request->method, $request->absoluteUri, [
            'signature-input' => $request->headers['signature-input'],
        ]);

        $this->expectException(MissingSignatureException::class);
        $this->expectExceptionMessage('"sig1" but the Signature header has no such member');

        $this->verifier->verify($request, [$this->public]);
    }

    public function testUnknownTagIsSkippedAndTheRequestHasNoUsableSignature(): void
    {
        $request = $this->crafted('GET', 'https://shop.test/x', '("@method" "@authority" "@path");created=' . self::NOW . ';keyid="agent-key";tag="other"');

        $this->expectException(MissingSignatureException::class);
        $this->expectExceptionMessage('"other"');

        $this->verifier->verify($request, [$this->public]);
    }

    public function testWebBotAuthSignatureWithoutExpiresIsInvalid(): void
    {
        $request = $this->crafted('GET', 'https://shop.test/x', '("@method" "@authority" "@path");created=' . self::NOW . ';keyid="' . $this->public->thumbprint . '";tag="web-bot-auth"');

        $this->expectException(SignatureInvalidException::class);
        $this->expectExceptionMessage('both created and expires');

        $this->verifier->verify($request, [$this->public]);
    }

    public function testWebBotAuthSignatureWithoutCreatedIsInvalid(): void
    {
        $request = $this->crafted('GET', 'https://shop.test/x', '("@method" "@authority" "@path");expires=' . (self::NOW + 60) . ';keyid="' . $this->public->thumbprint . '";tag="web-bot-auth"');

        $this->expectException(SignatureInvalidException::class);
        $this->expectExceptionMessage('both created and expires');

        $this->verifier->verify($request, [$this->public]);
    }

    public function testWebBotAuthSignatureIsLocatedByThumbprint(): void
    {
        $request = $this->crafted('GET', 'https://shop.test/x', $this->params(['"@method"', '"@authority"', '"@path"'], created: self::NOW, expires: self::NOW + 60, keyId: $this->public->thumbprint, tag: 'web-bot-auth'));

        $result = $this->verifier->verify($request, [$this->public]);

        self::assertSame('web-bot-auth', $result->tag);
        self::assertSame(self::NOW + 60, $result->expires);
    }

    public function testWebBotAuthKeyIdThatIsTheKidButNotTheThumbprintIsNotFound(): void
    {
        $request = $this->crafted('GET', 'https://shop.test/x', $this->params(['"@method"', '"@authority"', '"@path"'], created: self::NOW, expires: self::NOW + 60, keyId: 'agent-key', tag: 'web-bot-auth'));

        $this->expectException(KeyNotFoundException::class);

        $this->verifier->verify($request, [$this->public]);
    }

    public function testUntaggedSignatureMayNameTheKeyByThumbprint(): void
    {
        $request = $this->crafted('GET', 'https://shop.test/x', $this->params(['"@method"', '"@authority"', '"@path"'], created: self::NOW, keyId: $this->public->thumbprint));

        self::assertTrue($this->verifier->verify($request, [$this->public])->verified);
    }

    public function testSignatureWithoutKeyIdIsInvalid(): void
    {
        $request = $this->crafted('GET', 'https://shop.test/x', '("@method" "@authority" "@path");created=' . self::NOW);

        $this->expectException(SignatureInvalidException::class);
        $this->expectExceptionMessage('no keyid');

        $this->verifier->verify($request, [$this->public]);
    }

    public function testUnknownKeyIsNotFound(): void
    {
        $request = $this->signedRequest('GET', 'https://shop.test/x');

        $this->expectException(KeyNotFoundException::class);
        $this->expectExceptionMessage('"agent-key"');

        $this->verifier->verify($request, []);
    }

    public function testKeyPublishedWithAnUnsupportedAlgorithmIsReportedAsSuch(): void
    {
        $request = $this->signedRequest('GET', 'https://shop.test/x');

        $this->expectException(UnsupportedAlgorithmException::class);

        $this->verifier->verify($request, [], ['agent-key']);
    }

    public function testKeyMarkedForEncryptionIsNotUsableForVerification(): void
    {
        $request = $this->signedRequest('GET', 'https://shop.test/x');
        $key = new PublicSigningKey('agent-key', SignatureAlgorithm::Es256, $this->public->publicKeyPem, $this->public->thumbprint, 'enc');

        $this->expectException(KeyNotFoundException::class);
        $this->expectExceptionMessage('not usable');

        $this->verifier->verify($request, [$key]);
    }

    public function testKeyWithoutTheVerifyOperationIsNotUsableForVerification(): void
    {
        $request = $this->signedRequest('GET', 'https://shop.test/x');
        $key = new PublicSigningKey('agent-key', SignatureAlgorithm::Es256, $this->public->publicKeyPem, $this->public->thumbprint, 'sig', ['sign']);

        $this->expectException(KeyNotFoundException::class);

        $this->verifier->verify($request, [$key]);
    }

    public function testDeclaredAlgorithmThatMatchesTheKeyIsAccepted(): void
    {
        $request = $this->crafted('GET', 'https://shop.test/x', $this->params(['"@method"', '"@authority"', '"@path"'], created: self::NOW, keyId: 'agent-key', alg: 'ecdsa-p256-sha256'));

        self::assertSame(SignatureAlgorithm::Es256, $this->verifier->verify($request, [$this->public])->algorithm);
    }

    public function testDeclaredAlgorithmThatContradictsTheKeyIsInvalid(): void
    {
        $request = $this->crafted('GET', 'https://shop.test/x', $this->params(['"@method"', '"@authority"', '"@path"'], created: self::NOW, keyId: 'agent-key', alg: 'ecdsa-p384-sha384'));

        $this->expectException(SignatureInvalidException::class);
        $this->expectExceptionMessage('does not match key');

        $this->verifier->verify($request, [$this->public]);
    }

    public function testUnknownDeclaredAlgorithmIsUnsupported(): void
    {
        $request = $this->crafted('GET', 'https://shop.test/x', $this->params(['"@method"', '"@authority"', '"@path"'], created: self::NOW, keyId: 'agent-key', alg: 'rsa-pss-sha512'));

        $this->expectException(UnsupportedAlgorithmException::class);

        $this->verifier->verify($request, [$this->public]);
    }

    public function testAlteredPathBreaksTheSignature(): void
    {
        $request = $this->signedRequest('GET', 'https://shop.test/a');
        $altered = new HttpRequest($request->method, 'https://shop.test/b', $request->headers);

        $this->expectException(SignatureInvalidException::class);
        $this->expectExceptionMessage('does not verify');

        $this->verifier->verify($altered, [$this->public]);
    }

    public function testSignatureFromAnotherKeyIsInvalid(): void
    {
        $request = $this->signedRequest('GET', 'https://shop.test/a');
        $other = (new DefaultSigningKeyManager())->toPublicKey((new DefaultSigningKeyManager())->generate('agent-key'));

        $this->expectException(SignatureInvalidException::class);

        $this->verifier->verify($request, [$other]);
    }

    /**
     * @return iterable<string, array{string, array<string, string>, string, string}>
     */
    public static function insufficientCoverage(): iterable
    {
        yield 'method' => ['"@method"', [], 'https://shop.test/x', ''];
        yield 'authority' => ['"@authority"', [], 'https://shop.test/x', ''];
        yield 'path' => ['"@path"', [], 'https://shop.test/x', ''];
        yield 'query when present' => ['"@query"', [], 'https://shop.test/x?a=1', ''];
        yield 'ucp-agent when present' => ['"ucp-agent"', ['ucp-agent' => 'profile="https://a.test/p"'], 'https://shop.test/x', ''];
        yield 'idempotency-key when present' => ['"idempotency-key"', ['idempotency-key' => 'abc'], 'https://shop.test/x', ''];
        yield 'signature-agent when present' => ['"signature-agent";key="sig1"', ['signature-agent' => 'sig1="https://a.test"'], 'https://shop.test/x', ''];
        yield 'content-digest when body present' => ['"content-digest"', ['content-type' => 'application/json'], 'https://shop.test/x', '{}'];
        yield 'content-type when body present' => ['"content-type"', ['content-type' => 'application/json'], 'https://shop.test/x', '{}'];
    }

    /**
     * @dataProvider insufficientCoverage
     *
     * @param array<string, string> $headers
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('insufficientCoverage')]
    public function testSignatureThatLeavesOutARequiredComponentIsRejected(string $omitted, array $headers, string $uri, string $body): void
    {
        $signer = new Rfc9421RequestSigner($this->signerClock());
        $unsigned = new HttpRequest('POST', $uri, $headers, [], $body);
        $components = array_values(array_filter($signer->defaultComponents($unsigned), static fn (string $component): bool => $component !== $omitted));
        self::assertNotContains($omitted, $components);
        $request = $this->withHeaders($unsigned, $signer->sign($unsigned, $this->private, $components));

        try {
            $this->verifier->verify($request, [$this->public]);
            self::fail('The signature was accepted.');
        } catch (SignatureInvalidException $e) {
            self::assertStringStartsWith('coverage_insufficient:', $e->getMessage());
            self::assertStringContainsString($omitted, $e->getMessage());
        }
    }

    public function testCoverageEnforcementCanBeSwitchedOffForForeignVectors(): void
    {
        $lenient = new Rfc9421RequestVerifier($this->clockAt(self::NOW), enforceUcpCoverage: false);
        $request = $this->crafted('GET', 'https://shop.test/x', $this->params(['"@method"'], created: self::NOW, keyId: 'agent-key'));

        self::assertTrue($lenient->verify($request, [$this->public])->verified);
    }

    public function testBodyWithoutACoveredDigestIsRejectedEvenWhenCoverageIsNotEnforced(): void
    {
        $lenient = new Rfc9421RequestVerifier($this->clockAt(self::NOW), enforceUcpCoverage: false);
        $request = $this->crafted('POST', 'https://shop.test/x', $this->params(['"@method"'], created: self::NOW, keyId: 'agent-key'), '{}');

        $this->expectException(DigestMismatchException::class);
        $this->expectExceptionMessage('does not cover content-digest');

        $lenient->verify($request, [$this->public]);
    }

    public function testBodyThatDoesNotMatchTheSignedDigestIsRejected(): void
    {
        $request = $this->signedRequest('POST', 'https://shop.test/x', ['content-type' => 'application/json'], '{"a":1}');
        $tampered = new HttpRequest($request->method, $request->absoluteUri, $request->headers, [], '{"a":2}');

        $this->expectException(DigestMismatchException::class);

        $this->verifier->verify($tampered, [$this->public]);
    }

    public function testCreatedAtTheSkewLimitIsAcceptedAndOneSecondBeyondIsNot(): void
    {
        $this->assertFreshness(created: self::NOW + 60, expected: true);
        $this->assertFreshness(created: self::NOW + 61, expected: false);
    }

    public function testExpiredExactlyAtTheSkewLimitIsAcceptedAndOneSecondBeyondIsNot(): void
    {
        $this->assertFreshness(created: self::NOW - 100, expires: self::NOW - 60, expected: true);
        $this->assertFreshness(created: self::NOW - 100, expires: self::NOW - 61, expected: false);
    }

    public function testLifetimeAtTheMaximumIsAcceptedAndOneSecondBeyondIsNot(): void
    {
        $this->assertFreshness(created: self::NOW, expires: self::NOW + 300, expected: true);
        $this->assertFreshness(created: self::NOW, expires: self::NOW + 301, expected: false);
    }

    public function testSignatureWithoutExpiresAgeAtTheMaximumIsAcceptedAndOneSecondBeyondIsNot(): void
    {
        $this->assertFreshness(created: self::NOW - 300, expected: true);
        $this->assertFreshness(created: self::NOW - 301, expected: false);
    }

    public function testSignatureWithNeitherCreatedNorExpiresIsAccepted(): void
    {
        $request = $this->crafted('GET', 'https://shop.test/x', '("@method" "@authority" "@path");keyid="agent-key"');

        $result = $this->verifier->verify($request, [$this->public]);

        self::assertNull($result->created);
        self::assertNull($result->expires);
    }

    public function testCreatedIsNotRequiredWhenExpiresIsPresent(): void
    {
        $request = $this->crafted('GET', 'https://shop.test/x', '("@method" "@authority" "@path");keyid="agent-key";expires=' . (self::NOW + 10));

        self::assertSame(self::NOW + 10, $this->verifier->verify($request, [$this->public])->expires);
    }

    public function testFirstUsableSignatureWinsWhenAnEarlierOneFails(): void
    {
        $good = $this->signedRequest('GET', 'https://shop.test/x');
        $bad = ['signature-input' => 'bad=("@method" "@authority" "@path");created=' . self::NOW . ';keyid="unknown"', 'signature' => 'bad=:AAAA:'];
        $request = $this->withHeaders($good, [
            'signature-input' => $bad['signature-input'] . ', ' . $good->headers['signature-input'],
            'signature' => $bad['signature'] . ', ' . $good->headers['signature'],
        ]);

        $result = $this->verifier->verify($request, [$this->public]);

        self::assertSame('sig1', $result->label);
    }

    public function testWhenNoSignatureAuthenticatesTheFirstSkippedReasonIsRaised(): void
    {
        $good = $this->signedRequest('GET', 'https://shop.test/x');
        $other = $this->crafted('GET', 'https://shop.test/x', '("@method" "@authority" "@path");created=' . self::NOW . ';keyid="unknown"', label: 'sig2');
        $request = $this->withHeaders($good, [
            'signature-input' => $other->headers['signature-input'] . ', ' . $good->headers['signature-input'],
            'signature' => $other->headers['signature'] . ', ' . $good->headers['signature'],
        ]);

        $this->expectException(KeyNotFoundException::class);

        $this->verifier->verify($request, []);
    }

    public function testSignaturesListsEveryLabelWithoutVerifying(): void
    {
        $request = $this->signedRequest('GET', 'https://shop.test/x');

        $signatures = $this->verifier->signatures($request);

        self::assertCount(1, $signatures);
        self::assertSame('sig1', $signatures[0]->label);
        self::assertSame('agent-key', $signatures[0]->keyId);
    }

    private function assertFreshness(int $created, ?int $expires = null, bool $expected = true): void
    {
        $request = $this->crafted('GET', 'https://shop.test/x', $this->params(['"@method"', '"@authority"', '"@path"'], created: $created, expires: $expires, keyId: 'agent-key'));

        try {
            $this->verifier->verify($request, [$this->public]);
            self::assertTrue($expected, sprintf('created=%d expires=%s should have been rejected', $created, var_export($expires, true)));
        } catch (SignatureInvalidException) {
            self::assertFalse($expected, sprintf('created=%d expires=%s should have been accepted', $created, var_export($expires, true)));
        }
    }

    /**
     * @param array<string, string> $headers
     */
    private function signedRequest(string $method, string $uri, array $headers = [], string $body = ''): HttpRequest
    {
        $request = new HttpRequest($method, $uri, $headers, [], $body);

        return $this->withHeaders($request, (new Rfc9421RequestSigner($this->signerClock()))->sign($request, $this->private));
    }

    /**
     * Signs with a hand-written `@signature-params` so a test controls every parameter.
     */
    private function crafted(string $method, string $uri, string $signatureParams, string $body = '', string $label = 'sig1'): HttpRequest
    {
        $request = new HttpRequest($method, $uri, [], [], $body);
        $headers = [];
        if (preg_match('/^\(([^)]*)\)/', $signatureParams, $matches) !== 1) {
            self::fail('The signature parameters must start with a component list.');
        }
        $lines = [];
        foreach (explode(' ', $matches[1]) as $identifier) {
            $lines[] = [$identifier, (new SignatureComponentResolver())->resolveRequest($request, SignatureHeaderParser::parseComponent($identifier), $headers)];
        }

        $signature = (new HttpMessageSigner())->sign(SignatureBase::render($lines, $signatureParams), $this->private);

        return $this->withHeaders($request, [
            'signature-input' => $label . '=' . $signatureParams,
            'signature' => $label . '=:' . base64_encode($signature) . ':',
        ]);
    }

    /**
     * @param list<string> $identifiers
     */
    private function params(array $identifiers, ?int $created = null, ?int $expires = null, ?string $keyId = null, ?string $tag = null, ?string $alg = null): string
    {
        return '(' . implode(' ', $identifiers) . ')'
            . ($created === null ? '' : ';created=' . $created)
            . ($expires === null ? '' : ';expires=' . $expires)
            . ($keyId === null ? '' : ';keyid="' . $keyId . '"')
            . ($alg === null ? '' : ';alg="' . $alg . '"')
            . ($tag === null ? '' : ';tag="' . $tag . '"');
    }

    /**
     * @param array<string, string> $headers
     */
    private function withHeaders(HttpRequest $request, array $headers): HttpRequest
    {
        return new HttpRequest($request->method, $request->absoluteUri, $headers + $request->headers, $request->query, $request->body);
    }

    private function signerClock(): ClockInterface
    {
        return $this->clockAt(self::NOW);
    }

    private function clockAt(int $timestamp): ClockInterface
    {
        $clock = $this->createMock(ClockInterface::class);
        $clock->method('now')->willReturn((new \DateTimeImmutable())->setTimestamp($timestamp));

        return $clock;
    }
}
