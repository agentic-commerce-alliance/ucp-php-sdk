<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Storage;

/**
 * Raised when a secret cannot be encrypted or, more to the point, cannot be decrypted.
 *
 * Decryption never degrades to returning the stored text: a tampered value, a rotated secret or a
 * value bound to another context stops the request instead of leaking ciphertext as plaintext.
 */
final class SecretEncryptionException extends \RuntimeException
{
}
