<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Security;

use Ucp\Sdk\Enum\SignatureAlgorithm;

/**
 * A signing key this deployment owns, public and private halves both.
 */
final readonly class ManagedSigningKey
{
    public function __construct(
        public string $kid,
        public SignatureAlgorithm $algorithm,
        public string $publicKeyPem,
        #[\SensitiveParameter]
        public string $privateKeyPem,
        public string $status = 'active',
        public ?\DateTimeImmutable $createdAt = null,
        public ?\DateTimeImmutable $retireAt = null,
    ) {
    }
}
