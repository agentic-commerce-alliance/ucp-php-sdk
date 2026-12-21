<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Domain\Security;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Domain\Security\PublicSigningKey;
use Ucp\Sdk\Enum\SignatureAlgorithm;
use Ucp\Sdk\Security\Exception\InvalidKeyMaterialException;
use Ucp\Sdk\Security\Exception\UnsupportedAlgorithmException;

#[CoversClass(PublicSigningKey::class)]
final class PublicSigningKeyTest extends TestCase
{
    /** RFC 7517 appendix A.1, the EC P-256 public key. */
    private const P256 = [
        'kty' => 'EC',
        'crv' => 'P-256',
        'x' => 'MKBCTNIcKUSDii11ySs3526iDZ8AiTo7Tu6KPAqv7D4',
        'y' => '4Etl6SRW2YiLUrN5vfvVHuhp7x8PxltmWWlbbM4IFyM',
    ];

    /** RFC 8037 appendix A.2, the Ed25519 public key. */
    private const ED25519 = [
        'kty' => 'OKP',
        'crv' => 'Ed25519',
        'x' => '11qYAYKxCrfVS_7TyWQHOg7hcvPapiMlrwIaaPcHURo',
    ];

    public function testEd25519KeyThumbprintMatchesRfc8037AppendixA3(): void
    {
        $key = PublicSigningKey::fromJwk(self::ED25519);

        self::assertSame(SignatureAlgorithm::Ed25519, $key->algorithm);
        self::assertSame('kPrK_qmxVWaYVA9wwBF6Iuo3vVzz7TxHCTwXBygrS4k', $key->thumbprint);
        self::assertSame('kPrK_qmxVWaYVA9wwBF6Iuo3vVzz7TxHCTwXBygrS4k', $key->kid);
    }

    public function testP256KeyBecomesAPemOpensslCanRead(): void
    {
        $key = PublicSigningKey::fromJwk(self::P256 + ['kid' => 'rfc7517']);

        $resource = openssl_pkey_get_public($key->publicKeyPem);
        self::assertNotFalse($resource);
        $details = openssl_pkey_get_details($resource);
        self::assertIsArray($details);
        self::assertSame(OPENSSL_KEYTYPE_EC, $details['type']);
        self::assertIsArray($details['ec']);
        self::assertSame('prime256v1', $details['ec']['curve_name']);
        self::assertSame(base64_decode(strtr(self::P256['x'], '-_', '+/')), $details['ec']['x']);
        self::assertSame(base64_decode(strtr(self::P256['y'], '-_', '+/')), $details['ec']['y']);
        self::assertSame('rfc7517', $key->kid);
        self::assertSame(SignatureAlgorithm::Es256, $key->algorithm);
    }

    public function testPublishedMembersAreKeptWithTheDeclaredAlgorithm(): void
    {
        $key = PublicSigningKey::fromJwk(self::P256 + ['kid' => 'k1', 'alg' => 'ES256', 'use' => 'sig']);

        self::assertSame(
            ['kid' => 'k1', 'kty' => 'EC', 'crv' => 'P-256', 'x' => self::P256['x'], 'y' => self::P256['y'], 'alg' => 'ES256', 'use' => 'sig'],
            $key->toJwk(),
        );
    }

    public function testKeyWithoutKeyOpsMayVerify(): void
    {
        self::assertTrue(PublicSigningKey::fromJwk(self::P256)->canVerify());
    }

    public function testKeyOpsListingVerifyMayVerify(): void
    {
        $key = PublicSigningKey::fromJwk(self::P256 + ['key_ops' => ['sign', 'verify']]);

        self::assertSame(['sign', 'verify'], $key->keyOps);
        self::assertTrue($key->canVerify());
    }

    public function testKeyOpsWithoutVerifyMayNotVerify(): void
    {
        $key = PublicSigningKey::fromJwk(self::P256 + ['key_ops' => ['encrypt']]);

        self::assertFalse($key->canVerify());
    }

    public function testNonStringKeyOpsAreIgnored(): void
    {
        $key = PublicSigningKey::fromJwk(self::P256 + ['key_ops' => ['verify', 7, null]]);

        self::assertSame(['verify'], $key->keyOps);
    }

    public function testEncryptionKeyMayNotVerify(): void
    {
        self::assertFalse(PublicSigningKey::fromJwk(self::P256 + ['use' => 'enc'])->canVerify());
    }

    public function testKeyOpsThatIsNotAnArrayIsRejected(): void
    {
        $this->expectException(InvalidKeyMaterialException::class);
        $this->expectExceptionMessage('Key member "key_ops" must be an array.');

        PublicSigningKey::fromJwk(self::P256 + ['key_ops' => 'verify']);
    }

    public function testRsaKeyIsUnsupported(): void
    {
        $this->expectException(UnsupportedAlgorithmException::class);
        $this->expectExceptionMessage('Key type "RSA" on curve "P-256" is not supported.');

        PublicSigningKey::fromJwk(['kty' => 'RSA', 'crv' => 'P-256', 'x' => 'a', 'y' => 'b']);
    }

    public function testUnknownDeclaredAlgorithmIsUnsupported(): void
    {
        $this->expectException(UnsupportedAlgorithmException::class);
        $this->expectExceptionMessage('Key algorithm "RS256" is not supported.');

        PublicSigningKey::fromJwk(self::P256 + ['alg' => 'RS256']);
    }

    public function testDeclaredAlgorithmMustMatchTheCurve(): void
    {
        $this->expectException(InvalidKeyMaterialException::class);
        $this->expectExceptionMessage('Key algorithm "ES384" does not match curve "P-256".');

        PublicSigningKey::fromJwk(self::P256 + ['alg' => 'ES384']);
    }

    public function testEd25519CoordinateMustBeThirtyTwoBytes(): void
    {
        $this->expectException(InvalidKeyMaterialException::class);
        $this->expectExceptionMessage('An Ed25519 "x" member must be 32 base64url bytes.');

        PublicSigningKey::fromJwk(['kty' => 'OKP', 'crv' => 'Ed25519', 'x' => 'AAAA']);
    }

    public function testMissingMemberIsNamed(): void
    {
        $this->expectException(InvalidKeyMaterialException::class);
        $this->expectExceptionMessage('Key member "y" is required.');

        PublicSigningKey::fromJwk(['kty' => 'EC', 'crv' => 'P-256', 'x' => self::P256['x']]);
    }

    /**
     * @param array<mixed> $entry
     */
    #[DataProvider('malformedMembers')]
    public function testMemberThatIsNotANonEmptyStringIsRejected(array $entry, string $member): void
    {
        $this->expectException(InvalidKeyMaterialException::class);
        $this->expectExceptionMessage(sprintf('Key member "%s" must be a non-empty string.', $member));

        PublicSigningKey::fromJwk($entry);
    }

    /**
     * @return iterable<string, array{array<mixed>, string}>
     */
    public static function malformedMembers(): iterable
    {
        yield 'integer crv' => [['crv' => 5] + self::P256, 'crv'];
        yield 'blank kid' => [self::P256 + ['kid' => '  '], 'kid'];
        yield 'array use' => [self::P256 + ['use' => ['sig']], 'use'];
    }

    #[DataProvider('privateMembers')]
    public function testPrivateMemberIsRefusedEvenByTheTolerantEntryPoint(string $member): void
    {
        $this->expectException(InvalidKeyMaterialException::class);
        $this->expectExceptionMessage(sprintf('A published key must not carry the private member "%s".', $member));

        PublicSigningKey::tryFromJwk(self::P256 + [$member => 'secret']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function privateMembers(): iterable
    {
        foreach (['d', 'p', 'q', 'dp', 'dq', 'qi', 'oth', 'k'] as $member) {
            yield $member => [$member];
        }
    }

    public function testTolerantEntryPointReturnsNullForAnUnsupportedKey(): void
    {
        self::assertNull(PublicSigningKey::tryFromJwk(['kty' => 'RSA', 'crv' => 'x']));
    }

    public function testTolerantEntryPointReturnsTheKeyWhenSupported(): void
    {
        self::assertSame(SignatureAlgorithm::Es256, PublicSigningKey::tryFromJwk(self::P256)?->algorithm);
    }
}
