<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Security;

use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Security\EcdsaSignatureCodec;
use Ucp\Sdk\Security\Exception\SignatureInvalidException;

/**
 * Round trips against an independent encoder live in EcdsaRawSignatureFixturesTest; this covers
 * the malformed-input branches, using hand-written DER.
 */
final class EcdsaSignatureCodecTest extends TestCase
{
    private EcdsaSignatureCodec $codec;

    protected function setUp(): void
    {
        $this->codec = new EcdsaSignatureCodec();
    }

    public function testDerWithSignPaddingBecomesFixedWidth(): void
    {
        $r = "\x80" . str_repeat("\x11", 31);
        $s = "\x01" . str_repeat("\x22", 31);
        $der = "\x30\x45\x02\x21\x00" . $r . "\x02\x20" . $s;

        self::assertSame($r . $s, $this->codec->derToRaw($der, 32));
    }

    public function testDerWithShortIntegersIsLeftPadded(): void
    {
        $der = "\x30\x06\x02\x01\x05\x02\x01\x07";

        self::assertSame(str_repeat("\x00", 31) . "\x05" . str_repeat("\x00", 31) . "\x07", $this->codec->derToRaw($der, 32));
    }

    public function testRawToDerAddsSignPaddingAndTrimsLeadingZeros(): void
    {
        $raw = "\x80" . str_repeat("\x11", 31) . "\x00\x00" . str_repeat("\x22", 30);

        self::assertSame("\x30\x43\x02\x21\x00\x80" . str_repeat("\x11", 31) . "\x02\x1e" . str_repeat("\x22", 30), $this->codec->rawToDer($raw, 32));
    }

    public function testAllZeroCoordinateEncodesAsASingleZeroByte(): void
    {
        self::assertSame("\x30\x06\x02\x01\x00\x02\x01\x01", $this->codec->rawToDer(str_repeat("\x00", 31) . "\x00" . str_repeat("\x00", 31) . "\x01", 32));
    }

    public function testRawToDerRejectsWrongLengths(): void
    {
        foreach ([63, 65, 0] as $length) {
            try {
                $this->codec->rawToDer(str_repeat('a', $length), 32);
                self::fail('Expected a rejection for length ' . $length);
            } catch (SignatureInvalidException $e) {
                self::assertStringContainsString('64-byte', $e->getMessage());
            }
        }
    }

    public function testLongFormLengthIsDecoded(): void
    {
        $r = str_repeat("\x11", 48);
        $s = str_repeat("\x22", 48);
        $der = "\x30\x81\x64\x02\x30" . $r . "\x02\x30" . $s;

        self::assertSame($r . $s, $this->codec->derToRaw($der, 48));
    }

    public function testNotASequenceIsRejected(): void
    {
        $this->expectRejection('not a sequence', "\x31\x06\x02\x01\x05\x02\x01\x07");
    }

    public function testEmptyInputIsRejected(): void
    {
        $this->expectRejection('not a sequence', '');
    }

    public function testSequenceLengthMustMatchTheContents(): void
    {
        $this->expectRejection('does not match', "\x30\x05\x02\x01\x05\x02\x01\x07");
    }

    public function testMissingLengthIsRejected(): void
    {
        $this->expectRejection('truncated', "\x30");
    }

    public function testIndefiniteLengthIsRejected(): void
    {
        $this->expectRejection('unsupported length', "\x30\x80\x02\x01\x05\x02\x01\x07");
    }

    public function testOversizedLengthOfLengthIsRejected(): void
    {
        $this->expectRejection('unsupported length', "\x30\x85\x00\x00\x00\x00\x06\x02\x01\x05\x02\x01\x07");
    }

    public function testLengthBytesBeyondTheInputAreRejected(): void
    {
        $this->expectRejection('unsupported length', "\x30\x82\x01");
    }

    public function testComponentThatIsNotAnIntegerIsRejected(): void
    {
        $this->expectRejection('not a integer', "\x30\x06\x04\x01\x05\x02\x01\x07");
    }

    public function testZeroLengthIntegerIsRejected(): void
    {
        $this->expectRejection('integer is truncated', "\x30\x04\x02\x00\x02\x00");
    }

    public function testIntegerRunningPastTheInputIsRejected(): void
    {
        $this->expectRejection('integer is truncated', "\x30\x06\x02\x09\x05\x02\x01\x07");
    }

    public function testTrailingBytesInsideTheSequenceAreRejected(): void
    {
        $this->expectRejection('trailing', "\x30\x09\x02\x01\x05\x02\x01\x07\x00\x00\x00");
    }

    public function testComponentWiderThanTheCurveIsRejected(): void
    {
        $this->expectRejection('wider than', "\x30\x08\x02\x02\x01\x01\x02\x02\x01\x01", 1);
    }

    public function testSecondComponentMissingIsRejected(): void
    {
        $this->expectRejection('', "\x30\x03\x02\x01\x05");
    }

    /**
     * @param positive-int $coordinateBytes
     */
    private function expectRejection(string $message, string $der, int $coordinateBytes = 32): void
    {
        try {
            $this->codec->derToRaw($der, $coordinateBytes);
        } catch (SignatureInvalidException $e) {
            self::assertStringContainsString($message, $e->getMessage());

            return;
        }

        self::fail('The malformed DER was accepted.');
    }

    public function testLongFormDerLengthOfAP521SignatureMatchesOpenssl(): void
    {
        // A P-521 signature is longer than 127 bytes, so its DER header uses the long length form.
        // openssl writes that header itself, which makes it the reference for both directions.
        $key = openssl_pkey_new(['curve_name' => 'secp521r1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        self::assertNotFalse($key);
        $der = '';
        self::assertTrue(openssl_sign('p-521 payload', $der, $key, OPENSSL_ALGO_SHA512));
        self::assertIsString($der);
        self::assertSame("\x81", $der[1], 'openssl is expected to use the long length form here');

        $raw = $this->codec->derToRaw($der, 66);

        self::assertSame(132, strlen($raw));
        self::assertSame($der, $this->codec->rawToDer($raw, 66));
    }
}
