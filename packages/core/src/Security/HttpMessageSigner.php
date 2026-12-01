<?php

declare(strict_types=1);

namespace Ucp\Sdk\Security;

use Ucp\Sdk\Domain\Security\ManagedSigningKey;
use Ucp\Sdk\Enum\SignatureAlgorithm;
use Ucp\Sdk\Security\Exception\InvalidKeyMaterialException;

/**
 * Signs and verifies a signature base with the raw wire encodings RFC 9421 defines.
 *
 * ECDSA is fixed-width `r || s`, 64 bytes on P-256 and 96 on P-384 (section 3.3.1). openssl only
 * speaks DER, so the codec converts at the edge. A signature of any other length is not
 * "close enough": there is deliberately no DER fallback, because accepting two encodings means
 * a peer's mistake is silently tolerated here and rejected everywhere else.
 *
 * @internal
 */
final class HttpMessageSigner
{
    public function __construct(
        private readonly EcdsaSignatureCodec $signatureCodec = new EcdsaSignatureCodec(),
        private readonly Ed25519KeyCodec $ed25519Codec = new Ed25519KeyCodec(),
    ) {
    }

    public function sign(string $base, ManagedSigningKey $key): string
    {
        if ($key->algorithm === SignatureAlgorithm::Ed25519) {
            return sodium_crypto_sign_detached($base, $this->ed25519Codec->secretKeyFromPem($key->privateKeyPem));
        }

        // Loading the key first keeps openssl from raising a PHP warning, which a framework error
        // handler would turn into an exception of the wrong type.
        $private = openssl_pkey_get_private($key->privateKeyPem);
        $der = '';
        if ($private === false || ! openssl_sign($base, $der, $private, $this->digest($key->algorithm)) || ! is_string($der)) {
            throw new InvalidKeyMaterialException(sprintf('Unable to sign with key "%s".', $key->kid));
        }

        return $this->signatureCodec->derToRaw($der, $key->algorithm->coordinateBytes());
    }

    public function verify(string $base, string $signature, string $publicKeyPem, SignatureAlgorithm $algorithm): bool
    {
        if ($algorithm === SignatureAlgorithm::Ed25519) {
            if (strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES) {
                return false;
            }

            return sodium_crypto_sign_verify_detached($signature, $base, $this->ed25519Codec->publicKeyFromPem($publicKeyPem));
        }

        $coordinateBytes = $algorithm->coordinateBytes();
        if (strlen($signature) !== $coordinateBytes * 2) {
            return false;
        }

        $public = openssl_pkey_get_public($publicKeyPem);
        if ($public === false) {
            return false;
        }

        return openssl_verify(
            $base,
            $this->signatureCodec->rawToDer($signature, $coordinateBytes),
            $public,
            $this->digest($algorithm),
        ) === 1;
    }

    private function digest(SignatureAlgorithm $algorithm): int
    {
        return $algorithm === SignatureAlgorithm::Es384 ? OPENSSL_ALGO_SHA384 : OPENSSL_ALGO_SHA256;
    }
}
