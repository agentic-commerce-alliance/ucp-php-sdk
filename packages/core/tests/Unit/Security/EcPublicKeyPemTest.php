<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Security;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Security\EcPublicKeyPem;
use Ucp\Sdk\Security\Exception\SignatureInvalidException;

/**
 * openssl is the independent party here: it generates the keys and reports their coordinates, and
 * the SEC1/RFC 5480 SubjectPublicKeyInfo assembled from those coordinates has to equal what it
 * wrote itself.
 */
#[CoversClass(EcPublicKeyPem::class)]
final class EcPublicKeyPemTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function curves(): iterable
    {
        yield 'P-256' => ['P-256', 'prime256v1'];
        yield 'P-384' => ['P-384', 'secp384r1'];
    }

    #[DataProvider('curves')]
    public function testAssembledPemEqualsTheOneOpensslWrote(string $curve, string $opensslCurve): void
    {
        [$pem, $x, $y] = $this->generate($opensslCurve);

        self::assertSame($pem, EcPublicKeyPem::fromCoordinates($curve, $this->base64Url($x), $this->base64Url($y)));
    }

    public function testRfc7517KeyAssemblesToTheDocumentedPoint(): void
    {
        $pem = EcPublicKeyPem::fromCoordinates('P-256', 'MKBCTNIcKUSDii11ySs3526iDZ8AiTo7Tu6KPAqv7D4', '4Etl6SRW2YiLUrN5vfvVHuhp7x8PxltmWWlbbM4IFyM');

        $details = openssl_pkey_get_details(openssl_pkey_get_public($pem) ?: self::fail('unreadable'));
        self::assertIsArray($details);
        self::assertIsArray($details['ec']);
        self::assertIsString($details['ec']['x']);
        self::assertIsString($details['ec']['y']);
        self::assertSame('30a0424cd21c2944838a2d75c92b37e76ea20d9f00893a3b4eee8a3c0aafec3e', bin2hex($details['ec']['x']));
        self::assertSame('e04b65e92456d9888b52b379bdfbd51ee869ef1f0fc65b6659695b6cce081723', bin2hex($details['ec']['y']));
    }

    public function testUnknownCurveIsRefused(): void
    {
        $this->expectException(SignatureInvalidException::class);
        $this->expectExceptionMessage('Unsupported curve "secp256k1".');

        EcPublicKeyPem::fromCoordinates('secp256k1', 'AA', 'AA');
    }

    #[DataProvider('badCoordinates')]
    public function testCoordinateTheCurveCannotHoldIsRefused(string $x): void
    {
        $this->expectException(SignatureInvalidException::class);
        $this->expectExceptionMessage('Public key coordinate is not a base64url value the curve can hold.');

        EcPublicKeyPem::fromCoordinates('P-256', $x, 'AQ');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badCoordinates(): iterable
    {
        yield 'not base64' => ['***'];
        yield 'empty' => [''];
        yield 'wider than the curve' => [rtrim(strtr(base64_encode(str_repeat("\x01", 33)), '+/', '-_'), '=')];
    }

    public function testPointThatIsNotOnTheCurveIsRefused(): void
    {
        $this->expectException(SignatureInvalidException::class);
        $this->expectExceptionMessage('Public key material is not a readable PEM public key.');

        EcPublicKeyPem::fromCoordinates('P-256', 'AQ', 'AQ');
    }

    public function testNormalizeRewritesAPemInCanonicalForm(): void
    {
        [$pem] = $this->generate('prime256v1');
        $lines = explode("\n", trim($pem));
        $reflowed = $lines[0] . "\n" . implode('', array_slice($lines, 1, -1)) . "\n" . end($lines) . "\n";

        self::assertSame($pem, EcPublicKeyPem::normalize($reflowed));
    }

    public function testNormalizeRefusesGarbage(): void
    {
        $this->expectException(SignatureInvalidException::class);
        $this->expectExceptionMessage('Public key material is not a readable PEM public key.');

        EcPublicKeyPem::normalize('not a key');
    }

    public function testEncodedCoordinateIsLeftPaddedForAKnownCurve(): void
    {
        self::assertSame(
            rtrim(strtr(base64_encode(str_repeat("\x00", 31) . "\x01"), '+/', '-_'), '='),
            EcPublicKeyPem::encodeCoordinate("\x01", 'P-256'),
        );
        self::assertSame($this->base64Url(str_repeat("\x00", 47) . "\x01"), EcPublicKeyPem::encodeCoordinate("\x01", 'P-384'));
    }

    public function testEncodedCoordinateOfAnUnknownCurveIsNotPadded(): void
    {
        self::assertSame('AQ', EcPublicKeyPem::encodeCoordinate("\x01", 'P-521'));
        self::assertSame('AQ', EcPublicKeyPem::encodeCoordinate("\x01", null));
    }

    /**
     * @return array{string, string, string} PEM, x and y as openssl reports them
     */
    private function generate(string $opensslCurve): array
    {
        $key = openssl_pkey_new(['curve_name' => $opensslCurve, 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        self::assertNotFalse($key);
        $details = openssl_pkey_get_details($key);
        self::assertIsArray($details);
        self::assertIsString($details['key']);
        self::assertIsArray($details['ec']);
        self::assertIsString($details['ec']['x']);
        self::assertIsString($details['ec']['y']);

        return [$details['key'], $details['ec']['x'], $details['ec']['y']];
    }

    private function base64Url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
