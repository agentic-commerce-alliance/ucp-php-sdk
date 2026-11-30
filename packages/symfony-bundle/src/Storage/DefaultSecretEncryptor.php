<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Storage;

/**
 * AES-256-GCM with a key derived per message through HKDF-SHA256 from the configured secret.
 *
 * Layout of the base64 payload: version byte, 16 byte salt, 12 byte IV, 16 byte tag, ciphertext.
 * The context is authenticated as additional data. Every failure throws.
 */
final class DefaultSecretEncryptor implements SecretEncryptorInterface
{
    private const VERSION = "\x01";
    private const CIPHER = 'aes-256-gcm';
    private const HKDF_INFO = 'ucp-sdk/secret-storage/v1';
    private const SALT_LENGTH = 16;
    private const IV_LENGTH = 12;
    private const TAG_LENGTH = 16;
    private const MIN_PAYLOAD_LENGTH = 1 + self::SALT_LENGTH + self::IV_LENGTH + self::TAG_LENGTH + 1;

    public function __construct(
        #[\SensitiveParameter]
        private readonly string $secret,
    ) {
        if ($secret === '') {
            throw new SecretEncryptionException('The storage encryption secret must not be empty.');
        }
    }

    public function encrypt(string $plainText, string $context = ''): string
    {
        if ($plainText === '') {
            throw new SecretEncryptionException('Secret material must not be empty.');
        }

        $salt = random_bytes(self::SALT_LENGTH);
        $iv = random_bytes(self::IV_LENGTH);
        $tag = '';
        $cipherText = openssl_encrypt($plainText, self::CIPHER, $this->deriveKey($salt), OPENSSL_RAW_DATA, $iv, $tag, $context, self::TAG_LENGTH);

        if ($cipherText === false) {
            throw new SecretEncryptionException('Unable to encrypt secret material.');
        }

        return base64_encode(self::VERSION . $salt . $iv . $tag . $cipherText);
    }

    public function decrypt(string $cipherText, string $context = ''): string
    {
        $payload = base64_decode($cipherText, true);
        if ($payload === false || strlen($payload) < self::MIN_PAYLOAD_LENGTH) {
            throw new SecretEncryptionException('Encrypted payload is malformed.');
        }

        if (! str_starts_with($payload, self::VERSION)) {
            throw new SecretEncryptionException('Encrypted payload uses an unsupported format.');
        }

        $salt = substr($payload, 1, self::SALT_LENGTH);
        $iv = substr($payload, 1 + self::SALT_LENGTH, self::IV_LENGTH);
        $tag = substr($payload, 1 + self::SALT_LENGTH + self::IV_LENGTH, self::TAG_LENGTH);
        $encrypted = substr($payload, 1 + self::SALT_LENGTH + self::IV_LENGTH + self::TAG_LENGTH);

        $plainText = openssl_decrypt($encrypted, self::CIPHER, $this->deriveKey($salt), OPENSSL_RAW_DATA, $iv, $tag, $context);
        if ($plainText === false) {
            throw new SecretEncryptionException('Unable to decrypt secret material: wrong secret, wrong context or tampered value.');
        }

        return $plainText;
    }

    private function deriveKey(string $salt): string
    {
        return hash_hkdf('sha256', $this->secret, 32, self::HKDF_INFO, $salt);
    }
}
