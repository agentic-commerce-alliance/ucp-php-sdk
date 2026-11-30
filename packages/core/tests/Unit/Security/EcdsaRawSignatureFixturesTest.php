<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Security;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Domain\Security\ManagedSigningKey;
use Ucp\Sdk\Enum\SignatureAlgorithm;
use Ucp\Sdk\Security\EcdsaSignatureCodec;
use Ucp\Sdk\Security\HttpMessageSigner;

/**
 * Signatures in Fixtures/Security/ecdsa-raw-signatures.json were produced by Python
 * `cryptography` (see generators/ecdsa_raw_signatures.py), so the raw r||s bytes and the DER
 * bytes are an independent implementation's answer for the same signature.
 */
final class EcdsaRawSignatureFixturesTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function fixtureCases(): iterable
    {
        $fixture = self::fixture();
        foreach ($fixture['curves'] as $curve => $data) {
            foreach ($data['cases'] as $case) {
                yield $curve . ' ' . $case['case'] => [$curve, $case['case']];
            }
        }
    }

    #[DataProvider('fixtureCases')]
    public function testPythonSignatureVerifiesAsFixedWidthRaw(string $curve, string $case): void
    {
        [$data, $message, $raw] = $this->load($curve, $case);

        self::assertTrue((new HttpMessageSigner())->verify($message, $raw, $data['public_key_pem'], SignatureAlgorithm::fromIdentifier($data['alg'])));
    }

    #[DataProvider('fixtureCases')]
    public function testPythonSignatureIsRejectedWhenTamperedWith(string $curve, string $case): void
    {
        [$data, $message, $raw] = $this->load($curve, $case);

        self::assertFalse((new HttpMessageSigner())->verify($message . '!', $raw, $data['public_key_pem'], SignatureAlgorithm::fromIdentifier($data['alg'])));
    }

    #[DataProvider('fixtureCases')]
    public function testDerEncodingOfTheSameSignatureIsRejected(string $curve, string $case): void
    {
        [$data, $message] = $this->load($curve, $case);
        $der = base64_decode(self::caseData($curve, $case)['signature_der_b64'], true);
        self::assertIsString($der);

        self::assertFalse((new HttpMessageSigner())->verify($message, $der, $data['public_key_pem'], SignatureAlgorithm::fromIdentifier($data['alg'])));
    }

    #[DataProvider('fixtureCases')]
    public function testLengthsOtherThanTheCoordinateWidthAreRejected(string $curve, string $case): void
    {
        [$data, $message, $raw] = $this->load($curve, $case);
        $algorithm = SignatureAlgorithm::fromIdentifier($data['alg']);
        $signer = new HttpMessageSigner();

        self::assertFalse($signer->verify($message, substr($raw, 1), $data['public_key_pem'], $algorithm));
        self::assertFalse($signer->verify($message, $raw . "\x00", $data['public_key_pem'], $algorithm));
        self::assertFalse($signer->verify($message, '', $data['public_key_pem'], $algorithm));
    }

    #[DataProvider('fixtureCases')]
    public function testCodecReproducesPythonsDerBytesFromTheRawSignature(string $curve, string $case): void
    {
        [$data, , $raw] = $this->load($curve, $case);
        $size = strlen($raw) / 2;
        self::assertGreaterThan(0, $size);
        $der = base64_decode(self::caseData($curve, $case)['signature_der_b64'], true);
        self::assertIsString($der);
        $codec = new EcdsaSignatureCodec();

        self::assertSame($der, $codec->rawToDer($raw, (int) $size));
        self::assertSame($raw, $codec->derToRaw($der, (int) $size));
        self::assertNotSame('', $data['alg']);
    }

    /**
     * @return iterable<string, array{SignatureAlgorithm, int}>
     */
    public static function algorithms(): iterable
    {
        yield 'ES256' => [SignatureAlgorithm::Es256, 64];
        yield 'ES384' => [SignatureAlgorithm::Es384, 96];
    }

    #[DataProvider('algorithms')]
    public function testOurSignaturesAreAlwaysExactlyFixedWidth(SignatureAlgorithm $algorithm, int $width): void
    {
        $key = (new \Ucp\Sdk\Security\DefaultSigningKeyManager())->generate('k', $algorithm);
        $signer = new HttpMessageSigner();

        for ($i = 0; $i < 600; ++$i) {
            $signature = $signer->sign('message ' . $i, $key);
            self::assertSame($width, strlen($signature), 'iteration ' . $i);
            self::assertTrue($signer->verify('message ' . $i, $signature, $key->publicKeyPem, $algorithm));
        }
    }

    public function testSigningWithAnUnusablePrivateKeyFails(): void
    {
        $key = new ManagedSigningKey('k', SignatureAlgorithm::Es256, 'pub', 'not a key');

        $this->expectException(\Ucp\Sdk\Security\Exception\InvalidKeyMaterialException::class);

        (new HttpMessageSigner())->sign('x', $key);
    }

    public function testVerifyingWithAnUnusablePublicKeyIsAFailureNotAWarning(): void
    {
        self::assertFalse((new HttpMessageSigner())->verify('x', str_repeat('a', 64), 'not a key', SignatureAlgorithm::Es256));
    }

    /**
     * @return array{array{alg: string, public_key_pem: string, cases: list<array<string, string>>}, string, string}
     */
    private function load(string $curve, string $case): array
    {
        $data = self::fixture()['curves'][$curve];
        $caseData = self::caseData($curve, $case);
        $message = base64_decode($caseData['message_b64'], true);
        $raw = base64_decode($caseData['signature_raw_b64'], true);
        self::assertIsString($message);
        self::assertIsString($raw);

        return [$data, $message, $raw];
    }

    /**
     * @return array<string, string>
     */
    private static function caseData(string $curve, string $case): array
    {
        foreach (self::fixture()['curves'][$curve]['cases'] as $candidate) {
            if ($candidate['case'] === $case) {
                return $candidate;
            }
        }

        throw new \LogicException('Unknown fixture case.');
    }

    /**
     * @return array{curves: array<string, array{alg: string, public_key_pem: string, cases: list<array<string, string>>}>}
     */
    private static function fixture(): array
    {
        $json = file_get_contents(__DIR__ . '/../../Fixtures/Security/ecdsa-raw-signatures.json');
        self::assertIsString($json);

        /** @var array{curves: array<string, array{alg: string, public_key_pem: string, cases: list<array<string, string>>}>} $decoded */
        $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

        return $decoded;
    }
}
