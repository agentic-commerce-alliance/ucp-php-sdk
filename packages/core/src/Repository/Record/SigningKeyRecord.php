<?php

declare(strict_types=1);

namespace Ucp\Sdk\Repository\Record;

/**
 * A merchant signing key as storage keeps it. `$privateKeyPem` is plaintext here; encrypting it
 * at rest is the adapter's job.
 */
final readonly class SigningKeyRecord
{
    /**
     * @param int|null $createdAt Unix timestamp
     * @param int|null $retireAt Unix timestamp at which the key stops being published
     */
    public function __construct(
        public string $kid,
        public string $publicKeyPem,
        public string $privateKeyPem,
        public string $algorithm,
        public string $keyType = 'EC',
        public string $use = 'sig',
        public SigningKeyStatus $status = SigningKeyStatus::Active,
        public ?string $curve = null,
        public ?int $createdAt = null,
        public ?int $retireAt = null,
    ) {
    }
}
