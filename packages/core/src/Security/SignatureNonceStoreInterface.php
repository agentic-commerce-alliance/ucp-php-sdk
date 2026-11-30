<?php

declare(strict_types=1);

namespace Ucp\Sdk\Security;

/**
 * Remembers signature nonces so a signed request cannot be replayed.
 *
 * Implementations must make {@see self::consume()} atomic: two concurrent requests carrying the
 * same nonce must not both be told they are first.
 */
interface SignatureNonceStoreInterface
{
    /**
     * Records the nonce for the key that used it.
     *
     * @param string $scope     what the key belongs to, normally the URL its set was fetched from
     * @param string $keyId     the `kid` of the verifying key
     * @param string $nonce     the signature's `nonce` parameter
     * @param \DateTimeImmutable $expiresAt when the nonce may be forgotten, because the signature
     *                                      it came with can no longer verify
     *
     * @return bool true when this is the first use, false when it was seen before
     */
    public function consume(string $scope, string $keyId, string $nonce, \DateTimeImmutable $expiresAt): bool;
}
