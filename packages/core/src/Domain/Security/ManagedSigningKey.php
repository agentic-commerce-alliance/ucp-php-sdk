<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Security;

use Ucp\Sdk\Enum\SignatureAlgorithm;

/**
 * A signing key this deployment owns, public and private halves both.
 */
final class ManagedSigningKey
{
    public function __construct(
        public readonly string $kid,
        public readonly SignatureAlgorithm $algorithm,
        public readonly string $publicKeyPem,
        #[\SensitiveParameter]
        public readonly string $privateKeyPem,
        public readonly string $status = 'active',
        public readonly ?\DateTimeImmutable $createdAt = null,
        public readonly ?\DateTimeImmutable $retireAt = null,
    ) {
    }
}
