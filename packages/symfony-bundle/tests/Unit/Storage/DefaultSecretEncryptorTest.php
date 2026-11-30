<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Tests\Unit\Storage;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Symfony\Storage\DefaultSecretEncryptor;
use Ucp\Sdk\Symfony\Storage\SecretEncryptionException;

#[CoversClass(DefaultSecretEncryptor::class)]
final class DefaultSecretEncryptorTest extends TestCase
{
    private DefaultSecretEncryptor $encryptor;

    protected function setUp(): void
    {
        $this->encryptor = new DefaultSecretEncryptor('a-storage-secret');
    }

    #[Test]
    public function itRoundTripsASecret(): void
    {
        $sealed = $this->encryptor->encrypt('-----BEGIN PRIVATE KEY-----', 'tenant' . "\0" . 'kid-1');

        self::assertNotSame('-----BEGIN PRIVATE KEY-----', $sealed);
        self::assertSame('-----BEGIN PRIVATE KEY-----', $this->encryptor->decrypt($sealed, 'tenant' . "\0" . 'kid-1'));
    }

    #[Test]
    public function theSamePlainTextSealsDifferentlyEachTime(): void
    {
        self::assertNotSame($this->encryptor->encrypt('secret'), $this->encryptor->encrypt('secret'));
    }

    #[Test]
    public function aTamperedCiphertextFailsToDecrypt(): void
    {
        $payload = (string) base64_decode($this->encryptor->encrypt('secret'), true);
        $tampered = base64_encode(substr($payload, 0, -1) . chr(ord($payload[strlen($payload) - 1]) ^ 1));

        $this->expectException(SecretEncryptionException::class);

        $this->encryptor->decrypt($tampered);
    }

    #[Test]
    public function aTamperedTagFailsToDecrypt(): void
    {
        $payload = (string) base64_decode($this->encryptor->encrypt('secret'), true);
        $tagOffset = 1 + 16 + 12;
        $tampered = base64_encode(substr($payload, 0, $tagOffset) . chr(ord($payload[$tagOffset]) ^ 1) . substr($payload, $tagOffset + 1));

        $this->expectException(SecretEncryptionException::class);

        $this->encryptor->decrypt($tampered);
    }

    #[Test]
    public function aDifferentSecretFailsToDecrypt(): void
    {
        $sealed = $this->encryptor->encrypt('secret');

        $this->expectException(SecretEncryptionException::class);

        (new DefaultSecretEncryptor('another-secret'))->decrypt($sealed);
    }

    #[Test]
    public function aValueSealedForAnotherContextFailsToDecrypt(): void
    {
        $sealed = $this->encryptor->encrypt('secret', 'row-1');

        $this->expectException(SecretEncryptionException::class);

        $this->encryptor->decrypt($sealed, 'row-2');
    }

    #[Test]
    public function textThatIsNotBase64FailsToDecrypt(): void
    {
        $this->expectException(SecretEncryptionException::class);
        $this->expectExceptionMessage('malformed');

        $this->encryptor->decrypt('not base64 !!');
    }

    #[Test]
    public function aTruncatedPayloadFailsToDecrypt(): void
    {
        $this->expectException(SecretEncryptionException::class);
        $this->expectExceptionMessage('malformed');

        $this->encryptor->decrypt(base64_encode("\x01short"));
    }

    #[Test]
    public function aPayloadWithAnUnknownVersionFailsToDecrypt(): void
    {
        $payload = (string) base64_decode($this->encryptor->encrypt('secret'), true);

        $this->expectException(SecretEncryptionException::class);
        $this->expectExceptionMessage('unsupported format');

        $this->encryptor->decrypt(base64_encode("\x02" . substr($payload, 1)));
    }

    #[Test]
    public function plainStoredTextIsNeverReturnedAsPlainText(): void
    {
        $this->expectException(SecretEncryptionException::class);

        $this->encryptor->decrypt(base64_encode(str_repeat('A', 64)));
    }

    #[Test]
    public function itRefusesToEncryptNothing(): void
    {
        $this->expectException(SecretEncryptionException::class);

        $this->encryptor->encrypt('');
    }

    #[Test]
    public function itRefusesAnEmptySecret(): void
    {
        $this->expectException(SecretEncryptionException::class);

        new DefaultSecretEncryptor('');
    }
}
