<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Security;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Security\Ed25519KeyCodec;
use Ucp\Sdk\Security\Exception\SignatureInvalidException;

/**
 * The key pair is the one printed in RFC 8410 section 10.3, so the PEM encodings are checked
 * against a published document and not against this codec's own output.
 */
#[CoversClass(Ed25519KeyCodec::class)]
final class Ed25519KeyCodecTest extends TestCase
{
    private const SEED_HEX = 'd4ee72dbf913584ad5b6d8f1f769f8ad3afe7c28cbf1d4fbe097a88f44755842';

    private const PUBLIC_HEX = '19bf44096984cdfe8541bac167dc3b96c85086aa30b6b6cb0c5c38ad703166e1';

    private const PUBLIC_PEM = "-----BEGIN PUBLIC KEY-----\nMCowBQYDK2VwAyEAGb9ECWmEzf6FQbrBZ9w7lshQhqowtrbLDFw4rXAxZuE=\n-----END PUBLIC KEY-----\n";

    private const PRIVATE_PEM = "-----BEGIN PRIVATE KEY-----\nMC4CAQAwBQYDK2VwBCIEINTuctv5E1hK1bbY8fdp+K06/nwoy/HU++CXqI9EdVhC\n-----END PRIVATE KEY-----\n";

    private Ed25519KeyCodec $codec;

    protected function setUp(): void
    {
        $this->codec = new Ed25519KeyCodec();
    }

    public function testPublicKeyEncodesToTheRfc8410Pem(): void
    {
        self::assertSame(self::PUBLIC_PEM, $this->codec->publicKeyToPem(hex2bin(self::PUBLIC_HEX) ?: ''));
    }

    public function testPublicKeyDecodesFromTheRfc8410Pem(): void
    {
        self::assertSame(self::PUBLIC_HEX, bin2hex($this->codec->publicKeyFromPem(self::PUBLIC_PEM)));
    }

    public function testSecretKeyEncodesToTheRfc8410Pem(): void
    {
        $secret = (hex2bin(self::SEED_HEX) ?: '') . (hex2bin(self::PUBLIC_HEX) ?: '');

        self::assertSame(self::PRIVATE_PEM, $this->codec->secretKeyToPem($secret));
    }

    public function testSecretKeyDecodesToSeedAndPublicKey(): void
    {
        self::assertSame(self::SEED_HEX . self::PUBLIC_HEX, bin2hex($this->codec->secretKeyFromPem(self::PRIVATE_PEM)));
    }

    public function testPublicKeyOfAWrongLengthIsRefused(): void
    {
        $this->expectException(SignatureInvalidException::class);
        $this->expectExceptionMessage('An Ed25519 public key is 32 bytes.');

        $this->codec->publicKeyToPem(str_repeat("\x00", 31));
    }

    public function testSecretKeyOfAWrongLengthIsRefused(): void
    {
        $this->expectException(SignatureInvalidException::class);
        $this->expectExceptionMessage('An Ed25519 secret key is 64 bytes.');

        $this->codec->secretKeyToPem(str_repeat("\x00", 32));
    }

    public function testPemThatIsNotBase64IsRefused(): void
    {
        $this->expectException(SignatureInvalidException::class);
        $this->expectExceptionMessage('Key is not valid PEM.');

        $this->codec->publicKeyFromPem("-----BEGIN PUBLIC KEY-----\n***\n-----END PUBLIC KEY-----\n");
    }

    public function testPublicKeyReadWithTheWrongKindIsRefused(): void
    {
        $this->expectException(SignatureInvalidException::class);
        $this->expectExceptionMessage('Not an Ed25519 public key.');

        $this->codec->publicKeyFromPem(self::PRIVATE_PEM);
    }

    public function testSecretKeyReadFromAPublicKeyIsRefused(): void
    {
        $this->expectException(SignatureInvalidException::class);
        $this->expectExceptionMessage('Not an Ed25519 private key.');

        $this->codec->secretKeyFromPem(self::PUBLIC_PEM);
    }

    public function testEcKeyIsNotAnEd25519Key(): void
    {
        $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        self::assertNotFalse($key);
        $details = openssl_pkey_get_details($key);
        self::assertIsArray($details);
        self::assertIsString($details['key']);

        $this->expectException(SignatureInvalidException::class);
        $this->expectExceptionMessage('Not an Ed25519 public key.');

        $this->codec->publicKeyFromPem($details['key']);
    }
}
