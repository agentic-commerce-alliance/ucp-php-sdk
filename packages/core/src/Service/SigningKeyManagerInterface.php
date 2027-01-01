<?php

declare(strict_types=1);

namespace Ucp\Sdk\Service;

use Ucp\Sdk\Domain\Security\ManagedSigningKey;
use Ucp\Sdk\Domain\Security\PublicSigningKey;
use Ucp\Sdk\Enum\SignatureAlgorithm;

/**
 * Creates signing keys and converts between their private, public and JWK forms.
 *
 * Choosing which key is active, persisting it and rotating it belong to the key repository;
 * this contract is only the cryptographic part.
 */
interface SigningKeyManagerInterface
{
    public function generate(string $kid, SignatureAlgorithm $algorithm = SignatureAlgorithm::Es256): ManagedSigningKey;

    public function toPublicKey(ManagedSigningKey $key): PublicSigningKey;

    /**
     * @param array<mixed> $jwk
     */
    public function publicKeyFromJwk(array $jwk): PublicSigningKey;
}
