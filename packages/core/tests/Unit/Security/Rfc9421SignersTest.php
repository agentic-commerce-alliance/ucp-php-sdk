<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Security;

use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Domain\Http\HttpResponse;
use Ucp\Sdk\Domain\Security\ManagedSigningKey;
use Ucp\Sdk\Security\ContentDigestService;
use Ucp\Sdk\Security\DefaultSigningKeyManager;
use Ucp\Sdk\Security\Exception\SignatureInvalidException;
use Ucp\Sdk\Security\Rfc9421RequestSigner;
use Ucp\Sdk\Security\Rfc9421RequestVerifier;
use Ucp\Sdk\Security\Rfc9421ResponseSigner;
use Ucp\Sdk\Service\ClockInterface;

/**
 * Shape of what the signers emit. Whether a foreign peer accepts it is a separate question,
 * answered by Rfc9421PublishedVectorsTest (published B.2.4 / B.2.6) and
 * EcdsaRawSignatureFixturesTest (fixed-width r||s).
 */
final class Rfc9421SignersTest extends TestCase
{
    private const NOW = 1_700_000_000;

    private ManagedSigningKey $key;

    private ClockInterface $clock;

    protected function setUp(): void
    {
        $this->key = (new DefaultSigningKeyManager())->generate('merchant-key');
        $this->clock = $this->createMock(ClockInterface::class);
        $this->clock->method('now')->willReturn((new \DateTimeImmutable())->setTimestamp(self::NOW));
    }

    public function testDefaultComponentsOfABareGetAreMethodAuthorityAndPath(): void
    {
        $signer = new Rfc9421RequestSigner($this->clock);

        self::assertSame(['"@method"', '"@authority"', '"@path"'], $signer->defaultComponents(new HttpRequest('GET', 'https://shop.test/x')));
    }

    public function testDefaultComponentsGrowWithEveryPresentInput(): void
    {
        $signer = new Rfc9421RequestSigner($this->clock);
        $request = new HttpRequest('POST', 'https://shop.test/x?a=1', [
            'UCP-Agent' => 'profile="https://a.test"',
            'Signature-Agent' => 'sig1="https://a.test"',
            'Idempotency-Key' => 'k',
        ], [], '{}');

        self::assertSame([
            '"@method"', '"@authority"', '"@path"', '"@query"', '"ucp-agent"',
            '"signature-agent";key="sig1"', '"idempotency-key"', '"content-digest"', '"content-type"',
        ], $signer->defaultComponents($request));
    }

    public function testSignatureAgentComponentUsesTheRequestedLabel(): void
    {
        $signer = new Rfc9421RequestSigner($this->clock);
        $request = new HttpRequest('GET', 'https://shop.test/x', ['signature-agent' => 'agent1="https://a.test"']);

        self::assertContains('"signature-agent";key="agent1"', $signer->defaultComponents($request, 'agent1'));
    }

    public function testSignatureInputHasCreatedThenKeyIdAndNoAlg(): void
    {
        $headers = (new Rfc9421RequestSigner($this->clock))->sign(new HttpRequest('GET', 'https://shop.test/x'), $this->key);

        self::assertSame('sig1=("@method" "@authority" "@path");created=' . self::NOW . ';keyid="merchant-key"', $headers['signature-input']);
        self::assertStringNotContainsString('alg=', $headers['signature-input']);
        self::assertMatchesRegularExpression('/^sig1=:[A-Za-z0-9+\/]+=*:$/', $headers['signature']);
        self::assertSame(['signature-input', 'signature'], array_keys($headers));
    }

    public function testExpiresNonceAndTagAreEmittedInOrder(): void
    {
        $headers = (new Rfc9421RequestSigner($this->clock))->sign(
            new HttpRequest('GET', 'https://shop.test/x'),
            $this->key,
            label: 'sig9',
            expiresIn: 60,
            nonce: 'n-1',
            tag: 'web-bot-auth',
        );

        self::assertSame(
            'sig9=("@method" "@authority" "@path");created=' . self::NOW . ';expires=' . (self::NOW + 60) . ';keyid="merchant-key";nonce="n-1";tag="web-bot-auth"',
            $headers['signature-input'],
        );
        self::assertStringStartsWith('sig9=:', $headers['signature']);
    }

    public function testEs256SignatureIsExactly64BytesRaw(): void
    {
        $headers = (new Rfc9421RequestSigner($this->clock))->sign(new HttpRequest('GET', 'https://shop.test/x'), $this->key);

        self::assertSame(64, strlen((string) base64_decode(substr($headers['signature'], 6, -1), true)));
    }

    public function testBodyGetsADigestHeaderWhenTheRequestHasNone(): void
    {
        $request = new HttpRequest('POST', 'https://shop.test/x', ['content-type' => 'application/json'], [], '{"a":1}');

        $headers = (new Rfc9421RequestSigner($this->clock))->sign($request, $this->key);

        self::assertSame((new ContentDigestService())->compute('{"a":1}'), $headers['content-digest']);
        self::assertSame('content-digest', array_key_first($headers));
    }

    public function testExistingDigestHeaderIsKeptAndNotRepeated(): void
    {
        $digest = (new ContentDigestService())->compute('{"a":1}');
        $request = new HttpRequest('POST', 'https://shop.test/x', ['Content-Digest' => $digest, 'content-type' => 'application/json'], [], '{"a":1}');

        $headers = (new Rfc9421RequestSigner($this->clock))->sign($request, $this->key);

        self::assertArrayNotHasKey('content-digest', $headers);
    }

    public function testExplicitComponentListIsHonouredForWebhooks(): void
    {
        $request = new HttpRequest('POST', 'https://hook.test/in', ['content-type' => 'application/json', 'webhook-id' => 'w1'], [], '{}');

        $headers = (new Rfc9421RequestSigner($this->clock))->sign($request, $this->key, ['"@method"', '"@target-uri"', '"content-digest"', '"content-type"', '"webhook-id"']);

        self::assertStringStartsWith('sig1=("@method" "@target-uri" "content-digest" "content-type" "webhook-id");created=', $headers['signature-input']);
    }

    public function testControlCharacterInKeyIdIsRefused(): void
    {
        $key = new ManagedSigningKey("bad\nkid", $this->key->algorithm, $this->key->publicKeyPem, $this->key->privateKeyPem);

        $this->expectException(SignatureInvalidException::class);

        (new Rfc9421RequestSigner($this->clock))->sign(new HttpRequest('GET', 'https://shop.test/x'), $key);
    }

    public function testQuotesAndBackslashesInKeyIdAreEscaped(): void
    {
        $key = new ManagedSigningKey('a"b\\c', $this->key->algorithm, $this->key->publicKeyPem, $this->key->privateKeyPem);

        $headers = (new Rfc9421RequestSigner($this->clock))->sign(new HttpRequest('GET', 'https://shop.test/x'), $key);

        self::assertStringContainsString('keyid="a\\"b\\\\c"', $headers['signature-input']);
    }

    public function testResponseSignatureByDefaultIsNotBoundToTheRequest(): void
    {
        $response = (new Rfc9421ResponseSigner($this->clock))->sign(new HttpResponse(200, ['content-type' => 'application/json'], '{"ok":true}'), $this->key);

        self::assertSame(
            'sig1=("@status" "content-digest" "content-type");created=' . self::NOW . ';keyid="merchant-key"',
            $response->headers['signature-input'],
        );
        self::assertSame((new ContentDigestService())->compute('{"ok":true}'), $response->headers['content-digest']);
        self::assertSame('{"ok":true}', $response->body);
        self::assertSame(200, $response->statusCode);
    }

    public function testResponseWithoutBodyCoversOnlyTheStatus(): void
    {
        $response = (new Rfc9421ResponseSigner($this->clock))->sign(new HttpResponse(204), $this->key, label: 'resp');

        self::assertSame('resp=("@status");created=' . self::NOW . ';keyid="merchant-key"', $response->headers['signature-input']);
        self::assertArrayNotHasKey('content-digest', $response->headers);
        self::assertStringStartsWith('resp=:', $response->headers['signature']);
    }

    public function testResponseCanOptIntoBindingToTheRequest(): void
    {
        $request = new HttpRequest('GET', 'https://shop.test/x');

        $response = (new Rfc9421ResponseSigner($this->clock, bindToRequest: true))->sign(new HttpResponse(204), $this->key, $request);

        self::assertSame(
            'sig1=("@status" "@method";req "@target-uri";req);created=' . self::NOW . ';keyid="merchant-key"',
            $response->headers['signature-input'],
        );
    }

    public function testSignedRequestRoundTripsThroughTheVerifierWithTheSameKey(): void
    {
        $manager = new DefaultSigningKeyManager();
        $request = new HttpRequest('POST', 'https://shop.test/x?q=1', ['content-type' => 'application/json', 'ucp-agent' => 'profile="https://a.test"'], [], '{}');
        $headers = (new Rfc9421RequestSigner($this->clock))->sign($request, $this->key);

        $result = (new Rfc9421RequestVerifier($this->clock))->verify(
            new HttpRequest($request->method, $request->absoluteUri, $headers + $request->headers, [], $request->body),
            [$manager->toPublicKey($this->key)],
        );

        self::assertTrue($result->verified);
        self::assertTrue($result->contentDigestVerified);
    }
}
