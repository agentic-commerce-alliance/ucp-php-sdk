<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Bridge;

use Ucp\Sdk\Domain\Security\AgentKeyDirectory;
use Ucp\Sdk\Domain\Security\ManagedSigningKey;
use Ucp\Sdk\Domain\Security\PublicSigningKey;
use Ucp\Sdk\Enum\SignatureAlgorithm;
use Ucp\Sdk\Repository\ManagedSigningKeyRepositoryInterface;
use Ucp\Sdk\Repository\Record\SigningKeyRecord;
use Ucp\Sdk\Service\SigningKeyManagerInterface;

/**
 * Loads active/retiring managed signing keys from storage and converts them into a published
 * {@see AgentKeyDirectory} for discovery profiles and CLI validation. A host that builds a profile
 * of its own (a preview, a validation command) injects this service instead of copying it; the
 * service is public.
 */
final class PublishedSigningKeysResolver
{
    public function __construct(
        private readonly ManagedSigningKeyRepositoryInterface $keys,
        private readonly SigningKeyManagerInterface $keyManager,
    ) {
    }

    public function resolve(string $baseUri, ?string $tenantId): AgentKeyDirectory
    {
        $publicKeys = [];

        foreach ($this->keys->active($tenantId) as $record) {
            $publicKey = $this->toPublicKey($record);

            if ($publicKey !== null) {
                $publicKeys[] = $publicKey;
            }
        }

        return new AgentKeyDirectory(rtrim($baseUri, '/') . '/.well-known/ucp', $publicKeys);
    }

    private function toPublicKey(SigningKeyRecord $record): ?PublicSigningKey
    {
        $algorithm = SignatureAlgorithm::tryFrom($record->algorithm);

        if ($algorithm === null) {
            return null;
        }

        return $this->keyManager->toPublicKey(new ManagedSigningKey(
            $record->kid,
            $algorithm,
            $record->publicKeyPem,
            $record->privateKeyPem,
            $record->status->value,
        ));
    }
}
