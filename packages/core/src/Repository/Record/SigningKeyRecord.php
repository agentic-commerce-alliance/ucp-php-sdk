<?php

declare(strict_types=1);

namespace Ucp\Sdk\Repository\Record;

/**
 * A merchant signing key as storage keeps it. `$privateKeyPem` is plaintext here; encrypting it
 * at rest is the adapter's job.
 */
final class SigningKeyRecord
{
    /**
     * @param int|null $createdAt Unix timestamp
     * @param int|null $retireAt Unix timestamp at which the key stops being published
     */
    public function __construct(
        public readonly string $kid,
        public readonly string $publicKeyPem,
        public readonly string $privateKeyPem,
        public readonly string $algorithm,
        public readonly string $keyType = 'EC',
        public readonly string $use = 'sig',
        public readonly SigningKeyStatus $status = SigningKeyStatus::Active,
        public readonly ?string $curve = null,
        public readonly ?int $createdAt = null,
        public readonly ?int $retireAt = null,
    ) {
    }
}
