<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Storage;

use Ucp\Sdk\Service\ClockInterface;

/**
 * Removes what has outlived its use from every SDK repository, for every tenant.
 *
 * @internal
 */
final class StorageCleanupService
{
    public function __construct(
        private readonly StorageRepositories $repositories,
        private readonly ClockInterface $clock,
        private readonly StorageRetention $retention = new StorageRetention(),
    ) {
    }

    public function cleanup(): void
    {
        $now = $this->clock->now();
        $reference = $now->getTimestamp();

        $this->repositories->oauthStates->purgeExpired($reference);
        $this->repositories->idempotency->purgeExpired($reference);
        $this->repositories->negotiationSessions->purgeExpired($reference);
        $this->repositories->platformProfiles->purgeExpired($reference);
        $this->repositories->agentKeyDirectories->purgeExpired($reference);
        $this->repositories->signatureNonces->purgeExpired($reference - $this->retention->signatureNonceSeconds);
        // Not `$reference`: that would wipe the window in progress and reset every backoff the
        // moment it ends, which turns a fixed footprint into one shaped by the cron schedule.
        $this->repositories->discoveryBudget->purgeExpired($reference - $this->retention->discoverySeconds);
        $this->repositories->signingKeys->purgeRetired($now->sub(new \DateInterval($this->retention->retiredKey))->getTimestamp());
    }
}
