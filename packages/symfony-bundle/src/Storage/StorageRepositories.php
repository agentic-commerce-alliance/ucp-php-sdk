<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Storage;

use Ucp\Sdk\Repository\AgentKeyDirectoryCacheRepositoryInterface;
use Ucp\Sdk\Repository\DiscoveryBudgetRepositoryInterface;
use Ucp\Sdk\Repository\IdempotencyRepositoryInterface;
use Ucp\Sdk\Repository\ManagedSigningKeyRepositoryInterface;
use Ucp\Sdk\Repository\OAuthStateRepositoryInterface;
use Ucp\Sdk\Repository\PlatformProfileCacheRepositoryInterface;
use Ucp\Sdk\Repository\SignatureNonceRepositoryInterface;

/**
 * The seven SDK repositories that cleanup visits, kept together.
 *
 * @internal
 */
final class StorageRepositories
{
    public function __construct(
        public readonly OAuthStateRepositoryInterface $oauthStates,
        public readonly IdempotencyRepositoryInterface $idempotency,
        public readonly PlatformProfileCacheRepositoryInterface $platformProfiles,
        public readonly AgentKeyDirectoryCacheRepositoryInterface $agentKeyDirectories,
        public readonly SignatureNonceRepositoryInterface $signatureNonces,
        public readonly ManagedSigningKeyRepositoryInterface $signingKeys,
        public readonly DiscoveryBudgetRepositoryInterface $discoveryBudget,
    ) {
    }
}
