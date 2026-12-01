<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Security;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Domain\Security\PublicSigningKey;
use Ucp\Sdk\Security\Base64Url;
use Ucp\Sdk\Security\DefaultSigningKeyManager;
use Ucp\Sdk\Security\DetachedJwsSigner;

/**
 * The accepted values are produced by the Python `cryptography` package (see
 * Fixtures/Security/generators/detached_jws.py), not by this SDK, so a pass means a peer's
 * signature verifies here and not that our signer agrees with our verifier.
 */
#[CoversClass(DetachedJwsSigner::class)]
final class DetachedJwsSignerTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function algorithms(): iterable
    {
        yield 'ES256' => ['es256'];
        yield 'ES384' => ['es384'];
        yield 'EdDSA' => ['ed25519'];
    }

    #[DataProvider('algorithms')]
    public function testAJwsSignedByPythonVerifiesAgainstTheCheckoutWithoutItsAp2Member(string $case): void
    {
        [$checkout, $jws, $key] = $this->fixture($case);

        $result = (new DetachedJwsSigner())->verify($jws, $checkout, [$key]);

        self::assertTrue($result->verified, (string) $result->failureReason);
        self::assertSame('k-' . $case, $result->issuerKid);
    }

    #[DataProvider('algorithms')]
    public function testAJwsSignedByPythonVerifiesWhenTheCheckoutIsGivenAsJsonText(string $case): void
    {
        [$checkout, $jws, $key] = $this->fixture($case);

        $result = (new DetachedJwsSigner())->verify($jws, json_encode($checkout, JSON_THROW_ON_ERROR), [$key]);

        self::assertTrue($result->verified, (string) $result->failureReason);
    }

    public function testAChangedCheckoutDoesNotVerify(): void
    {
        [$checkout, $jws, $key] = $this->fixture('es256');
        $checkout['totals'] = [['type' => 'total', 'amount' => 1]];

        $result = (new DetachedJwsSigner())->verify($jws, $checkout, [$key]);

        self::assertFalse($result->verified);
        self::assertSame('merchant_authorization_invalid', $result->failureCode);
        self::assertStringContainsString('does not verify', (string) $result->failureReason);
    }

    public function testASignatureFromAnotherKeyDoesNotVerify(): void
    {
        [$checkout, $jws] = $this->fixture('es256');
        [, , $other] = $this->fixture('es384');
        $impostor = new PublicSigningKey('k-es256', $other->algorithm, $other->publicKeyPem, $other->thumbprint);

        $result = (new DetachedJwsSigner())->verify($jws, $checkout, [$impostor]);

        self::assertFalse($result->verified);
        self::assertStringContainsString('does not match the key', (string) $result->failureReason);
    }

    public function testAnUnknownKeyIdIsNamedInTheFailure(): void
    {
        [$checkout, $jws, $key] = $this->fixture('es256');
        $other = new PublicSigningKey('someone-else', $key->algorithm, $key->publicKeyPem, $key->thumbprint);

        $result = (new DetachedJwsSigner())->verify($jws, $checkout, [$other]);

        self::assertFalse($result->verified);
        self::assertStringContainsString('"k-es256"', (string) $result->failureReason);
    }

    public function testAKeyThatMayNotVerifyIsSkipped(): void
    {
        [$checkout, $jws, $key] = $this->fixture('es256');
        $encryptionOnly = new PublicSigningKey($key->kid, $key->algorithm, $key->publicKeyPem, $key->thumbprint, 'enc');

        $result = (new DetachedJwsSigner())->verify($jws, $checkout, [$encryptionOnly]);

        self::assertFalse($result->verified);
        self::assertStringContainsString('No key', (string) $result->failureReason);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function malformedValues(): iterable
    {
        yield 'compact JWS with an attached payload' => ['a.b.c', 'header..signature'];
        yield 'no separators' => ['abc', 'header..signature'];
        yield 'empty signature' => ['e30..', 'header..signature'];
        yield 'header that is not base64url' => ['!!..AAAA', 'not valid base64url JSON'];
        yield 'header that is not JSON' => [Base64Url::encode('nope') . '..AAAA', 'not valid base64url JSON'];
        yield 'header without kid' => [Base64Url::encode('{"alg":"ES256"}') . '..AAAA', 'string alg and kid'];
        yield 'header with a numeric alg' => [Base64Url::encode('{"alg":1,"kid":"k"}') . '..AAAA', 'string alg and kid'];
        yield 'header with crit' => [Base64Url::encode('{"alg":"ES256","kid":"k","crit":["x"]}') . '..AAAA', 'extension'];
        yield 'header with b64' => [Base64Url::encode('{"alg":"ES256","kid":"k","b64":false}') . '..AAAA', 'extension'];
        yield 'alg none' => [Base64Url::encode('{"alg":"none","kid":"k"}') . '..AAAA', 'not supported'];
        yield 'alg in the wrong case' => [Base64Url::encode('{"alg":"es256","kid":"k"}') . '..AAAA', 'not supported'];
        yield 'alg as the RFC 9421 identifier' => [Base64Url::encode('{"alg":"ecdsa-p256-sha256","kid":"k"}') . '..AAAA', 'not supported'];
        yield 'signature that is not base64url' => [Base64Url::encode('{"alg":"ES256","kid":"k"}') . '..!!', 'not valid base64url JSON'];
    }

    #[DataProvider('malformedValues')]
    public function testAMalformedValueFailsWithAReason(string $jws, string $expectedReason): void
    {
        $result = (new DetachedJwsSigner())->verify($jws, ['id' => 'chk_1'], []);

        self::assertFalse($result->verified);
        self::assertSame('merchant_authorization_invalid', $result->failureCode);
        self::assertStringContainsString($expectedReason, (string) $result->failureReason);
    }

    public function testTheSignedValueIsAHeaderThatNamesTheAlgorithmAndKeyFollowedByEmptyPayload(): void
    {
        $key = (new DefaultSigningKeyManager())->generate('merchant-1');

        $jws = (new DetachedJwsSigner())->sign(['id' => 'chk_1', 'ap2' => ['x' => 1]], $key);

        $parts = explode('.', $jws);
        self::assertCount(3, $parts);
        self::assertSame('', $parts[1]);
        self::assertSame('{"alg":"ES256","kid":"merchant-1"}', Base64Url::decode($parts[0]));
        self::assertSame(64, strlen((string) Base64Url::decode($parts[2])), 'ES256 signatures are fixed-width r||s.');
    }

    /**
     * @return array{array<mixed>, string, PublicSigningKey}
     */
    private function fixture(string $case): array
    {
        $file = dirname(__DIR__, 2) . '/Fixtures/Security/detached-jws.json';
        $data = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        self::assertIsArray($data['checkout'] ?? null);
        self::assertIsArray($data['cases'] ?? null);
        self::assertIsArray($data['cases'][$case] ?? null);
        $entry = $data['cases'][$case];
        self::assertIsString($entry['jws'] ?? null);
        self::assertIsArray($entry['jwk'] ?? null);

        return [$data['checkout'], $entry['jws'], PublicSigningKey::fromJwk($entry['jwk'])];
    }
}
