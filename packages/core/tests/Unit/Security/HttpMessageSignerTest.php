<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Security;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Enum\SignatureAlgorithm;
use Ucp\Sdk\Security\Ed25519KeyCodec;
use Ucp\Sdk\Security\HttpMessageSigner;

/**
 * Ed25519 verification against RFC 8032 section 7.1, test vector 1 (empty message).
 */
#[CoversClass(HttpMessageSigner::class)]
final class HttpMessageSignerTest extends TestCase
{
    private const PUBLIC_HEX = 'd75a980182b10ab7d54bfed3c964073a0ee172f3daa62325af021a68f707511a';

    private const SIGNATURE_HEX = 'e5564300c360ac729086e2cc806e828a84877f1eb8e5d974d873e065224901555fb8821590a33bacc61e39701cf9b46bd25bf5f0595bbe24655141438e7a100b';

    private HttpMessageSigner $signer;

    private string $publicPem;

    protected function setUp(): void
    {
        $this->signer = new HttpMessageSigner();
        $this->publicPem = (new Ed25519KeyCodec())->publicKeyToPem(hex2bin(self::PUBLIC_HEX) ?: '');
    }

    public function testRfc8032Vector1Verifies(): void
    {
        self::assertTrue($this->signer->verify('', hex2bin(self::SIGNATURE_HEX) ?: '', $this->publicPem, SignatureAlgorithm::Ed25519));
    }

    public function testRfc8032Vector1DoesNotVerifyAnotherMessage(): void
    {
        self::assertFalse($this->signer->verify('x', hex2bin(self::SIGNATURE_HEX) ?: '', $this->publicPem, SignatureAlgorithm::Ed25519));
    }

    public function testEd25519SignatureOfAWrongLengthIsRejectedWithoutAnyFallback(): void
    {
        $signature = hex2bin(self::SIGNATURE_HEX) ?: '';

        self::assertFalse($this->signer->verify('', substr($signature, 0, 63), $this->publicPem, SignatureAlgorithm::Ed25519));
        self::assertFalse($this->signer->verify('', $signature . "\x00", $this->publicPem, SignatureAlgorithm::Ed25519));
    }

    public function testEcdsaSignatureOfAWrongLengthIsRejected(): void
    {
        $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        self::assertNotFalse($key);
        $details = openssl_pkey_get_details($key);
        self::assertIsArray($details);
        self::assertIsString($details['key']);

        self::assertFalse($this->signer->verify('m', str_repeat("\x01", 63), $details['key'], SignatureAlgorithm::Es256));
    }

    public function testEcdsaSignatureWithAnUnreadablePublicKeyIsRejected(): void
    {
        self::assertFalse($this->signer->verify('m', str_repeat("\x01", 64), 'not a key', SignatureAlgorithm::Es256));
    }
}
