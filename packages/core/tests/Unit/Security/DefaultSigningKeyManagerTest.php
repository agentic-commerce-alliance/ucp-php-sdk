<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Security;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Enum\SignatureAlgorithm;
use Ucp\Sdk\Security\DefaultSigningKeyManager;
use Ucp\Sdk\Security\Exception\InvalidKeyMaterialException;
use Ucp\Sdk\Security\JwkThumbprint;

final class DefaultSigningKeyManagerTest extends TestCase
{
    /**
     * @return iterable<string, array{SignatureAlgorithm, string, string, int}>
     */
    public static function algorithms(): iterable
    {
        yield 'ES256' => [SignatureAlgorithm::Es256, 'EC', 'P-256', 32];
        yield 'ES384' => [SignatureAlgorithm::Es384, 'EC', 'P-384', 48];
        yield 'EdDSA' => [SignatureAlgorithm::Ed25519, 'OKP', 'Ed25519', 32];
    }

    #[DataProvider('algorithms')]
    public function testTheGeneratedKeyPublishesAJwkWithTheRightCurveAndCoordinateWidth(SignatureAlgorithm $algorithm, string $kty, string $crv, int $width): void
    {
        $manager = new DefaultSigningKeyManager();

        $jwk = $manager->toPublicKey($manager->generate('k-1', $algorithm))->toJwk();

        self::assertSame('k-1', $jwk['kid']);
        self::assertSame($kty, $jwk['kty']);
        self::assertSame($crv, $jwk['crv']);
        self::assertSame($algorithm->value, $jwk['alg']);
        self::assertSame($width, strlen((string) base64_decode(strtr($jwk['x'], '-_', '+/'), true)));
        self::assertArrayNotHasKey('d', $jwk, 'The private scalar must never reach a published JWK.');
    }

    #[DataProvider('algorithms')]
    public function testThePublishedThumbprintIsTheRfc7638ThumbprintOfThePublicMembers(SignatureAlgorithm $algorithm): void
    {
        $manager = new DefaultSigningKeyManager();

        $public = $manager->toPublicKey($manager->generate('k-1', $algorithm));
        $members = array_intersect_key($public->toJwk(), array_flip(['kty', 'crv', 'x', 'y']));

        self::assertSame((new JwkThumbprint())->compute($members), $public->thumbprint);
    }

    public function testTwoGeneratedKeysDiffer(): void
    {
        $manager = new DefaultSigningKeyManager();

        self::assertNotSame($manager->generate('a')->privateKeyPem, $manager->generate('a')->privateKeyPem);
    }

    public function testTheKeyRecordsWhenItWasCreated(): void
    {
        $key = (new DefaultSigningKeyManager())->generate('k-1');

        self::assertInstanceOf(\DateTimeImmutable::class, $key->createdAt);
        self::assertSame('active', $key->status);
    }

    public function testAnEd25519PrivateKeyIsNotExposedAsAnEcKey(): void
    {
        $key = (new DefaultSigningKeyManager())->generate('k-1', SignatureAlgorithm::Ed25519);

        self::assertStringContainsString('BEGIN PRIVATE KEY', $key->privateKeyPem);
        self::assertStringContainsString('BEGIN PUBLIC KEY', $key->publicKeyPem);
    }

    public function testAJwkWithPrivateMaterialIsRefused(): void
    {
        $manager = new DefaultSigningKeyManager();
        $jwk = $manager->toPublicKey($manager->generate('k-1'))->toJwk() + ['d' => 'AAAA'];

        $this->expectException(InvalidKeyMaterialException::class);

        $manager->publicKeyFromJwk($jwk);
    }

    public function testAnUnreadablePublicKeyIsRefused(): void
    {
        $manager = new DefaultSigningKeyManager();
        $key = new \Ucp\Sdk\Domain\Security\ManagedSigningKey('k', SignatureAlgorithm::Es256, 'not a pem', 'x');

        $this->expectException(InvalidKeyMaterialException::class);

        $manager->toPublicKey($key);
    }
}
