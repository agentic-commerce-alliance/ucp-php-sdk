<?php

declare(strict_types=1);

namespace Ucp\Sdk\Security;

use Ucp\Sdk\Domain\Security\ManagedSigningKey;
use Ucp\Sdk\Domain\Security\PublicSigningKey;
use Ucp\Sdk\Enum\SignatureAlgorithm;
use Ucp\Sdk\Security\Exception\InvalidKeyMaterialException;
use Ucp\Sdk\Service\ClockInterface;
use Ucp\Sdk\Service\SigningKeyManagerInterface;
use Ucp\Sdk\Service\SystemClock;

/**
 * Generates ES256, ES384 and Ed25519 keys with ext-openssl and ext-sodium.
 *
 * openssl cannot generate Ed25519 keys through the API this SDK targets, so those come from
 * libsodium and are wrapped in the fixed PKCS #8 and SPKI prefixes of RFC 8410.
 */
final class DefaultSigningKeyManager implements SigningKeyManagerInterface
{
    public function __construct(
        private readonly Ed25519KeyCodec $ed25519 = new Ed25519KeyCodec(),
        private readonly ClockInterface $clock = new SystemClock(),
    ) {
    }

    public function generate(string $kid, SignatureAlgorithm $algorithm = SignatureAlgorithm::Es256): ManagedSigningKey
    {
        $createdAt = $this->clock->now();

        if ($algorithm === SignatureAlgorithm::Ed25519) {
            $pair = sodium_crypto_sign_keypair();

            return new ManagedSigningKey(
                $kid,
                $algorithm,
                $this->ed25519->publicKeyToPem(sodium_crypto_sign_publickey($pair)),
                $this->ed25519->secretKeyToPem(sodium_crypto_sign_secretkey($pair)),
                createdAt: $createdAt,
            );
        }

        $resource = openssl_pkey_new([
            'private_key_type' => OPENSSL_KEYTYPE_EC,
            'curve_name' => $algorithm === SignatureAlgorithm::Es256 ? 'prime256v1' : 'secp384r1',
        ]);
        if ($resource === false) {
            throw new InvalidKeyMaterialException('openssl could not generate an EC key.');
        }

        $private = '';
        if (! openssl_pkey_export($resource, $private) || ! is_string($private)) {
            throw new InvalidKeyMaterialException('openssl could not export the generated key.');
        }

        $details = openssl_pkey_get_details($resource);
        if (! is_array($details) || ! is_string($details['key'] ?? null)) {
            throw new InvalidKeyMaterialException('openssl could not describe the generated key.');
        }

        return new ManagedSigningKey($kid, $algorithm, $details['key'], $private, createdAt: $createdAt);
    }

    public function toPublicKey(ManagedSigningKey $key): PublicSigningKey
    {
        if ($key->algorithm === SignatureAlgorithm::Ed25519) {
            $x = $this->ed25519->publicKeyFromPem($key->publicKeyPem);

            return PublicSigningKey::fromJwk([
                'kid' => $key->kid,
                'kty' => 'OKP',
                'crv' => 'Ed25519',
                'alg' => $key->algorithm->value,
                'x' => EcPublicKeyPem::encodeCoordinate($x, null),
            ]);
        }

        $resource = openssl_pkey_get_public($key->publicKeyPem);
        $details = $resource === false ? false : openssl_pkey_get_details($resource);
        $ec = is_array($details) ? ($details['ec'] ?? null) : null;
        if (! is_array($ec) || ! is_string($ec['x'] ?? null) || ! is_string($ec['y'] ?? null)) {
            throw new InvalidKeyMaterialException('The public key is not a readable EC key.');
        }

        $curve = $key->algorithm->curve();

        return PublicSigningKey::fromJwk([
            'kid' => $key->kid,
            'kty' => 'EC',
            'crv' => $curve,
            'alg' => $key->algorithm->value,
            'x' => EcPublicKeyPem::encodeCoordinate($ec['x'], $curve),
            'y' => EcPublicKeyPem::encodeCoordinate($ec['y'], $curve),
        ]);
    }

    public function publicKeyFromJwk(array $jwk): PublicSigningKey
    {
        return PublicSigningKey::fromJwk($jwk);
    }
}
