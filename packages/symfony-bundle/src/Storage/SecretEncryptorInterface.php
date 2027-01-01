<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Storage;

/**
 * Seals the secrets the default storage keeps at rest: private signing keys, OAuth refresh tokens
 * and stored idempotency response bodies.
 *
 * `$context` binds a ciphertext to the row it belongs to, so a value copied into another row does
 * not decrypt there.
 */
interface SecretEncryptorInterface
{
    /**
     * @throws SecretEncryptionException
     */
    public function encrypt(string $plainText, string $context = ''): string;

    /**
     * @throws SecretEncryptionException when the value is malformed, tampered with, sealed with
     *                                   another secret or bound to another context
     */
    public function decrypt(string $cipherText, string $context = ''): string;
}
