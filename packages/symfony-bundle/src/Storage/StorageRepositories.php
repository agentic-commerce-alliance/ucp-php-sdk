<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Storage;

use Ucp\Sdk\Repository\AgentKeyDirectoryCacheRepositoryInterface;
use Ucp\Sdk\Repository\DiscoveryBudgetRepositoryInterface;
use Ucp\Sdk\Repository\IdempotencyRepositoryInterface;
use Ucp\Sdk\Repository\ManagedSigningKeyRepositoryInterface;
use Ucp\Sdk\Repository\NegotiationSessionRepositoryInterface;
use Ucp\Sdk\Repository\OAuthStateRepositoryInterface;
use Ucp\Sdk\Repository\PlatformProfileCacheRepositoryInterface;
use Ucp\Sdk\Repository\SignatureNonceRepositoryInterface;

/**
 * The eight SDK repositories that cleanup visits, kept together.
 *
 * @internal
 */
final readonly class StorageRepositories
{
    public function __construct(
        public OAuthStateRepositoryInterface $oauthStates,
        public IdempotencyRepositoryInterface $idempotency,
        public NegotiationSessionRepositoryInterface $negotiationSessions,
        public PlatformProfileCacheRepositoryInterface $platformProfiles,
        public AgentKeyDirectoryCacheRepositoryInterface $agentKeyDirectories,
        public SignatureNonceRepositoryInterface $signatureNonces,
        public ManagedSigningKeyRepositoryInterface $signingKeys,
        public DiscoveryBudgetRepositoryInterface $discoveryBudget,
    ) {
    }
}
