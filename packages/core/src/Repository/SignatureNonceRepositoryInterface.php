<?php

declare(strict_types=1);

namespace Ucp\Sdk\Repository;

/**
 * Remembers signature nonces so a signed request cannot be replayed.
 *
 * A nonce is remembered until the signature it came with can no longer verify; after that a
 * replay fails on the signature's own lifetime, and the nonce may be forgotten.
 */
interface SignatureNonceRepositoryInterface
{
    /**
     * Whether the nonce is remembered for the key and tenant.
     */
    public function has(string $scope, string $keyId, string $nonce, ?string $tenantId = null): bool;

    /**
     * Records the nonce for the key that used it and says whether it was new.
     *
     * Atomic: of concurrent calls with the same nonce, exactly one gets true.
     *
     * @param string             $scope     what the key belongs to, normally the URL its set was fetched from
     * @param string             $keyId     the `kid` of the verifying key
     * @param string             $nonce     the signature's `nonce` parameter
     * @param \DateTimeImmutable $expiresAt when the nonce may be forgotten, because the signature
     *                                      it came with can no longer verify
     *
     * @return bool true when this is the first use, false when it was seen before
     */
    public function consume(string $scope, string $keyId, string $nonce, \DateTimeImmutable $expiresAt, ?string $tenantId = null): bool;

    /**
     * Forgets every nonce whose expiry is before the timestamp, for every tenant.
     */
    public function purgeExpired(int $nowUnixTimestamp): void;
}
