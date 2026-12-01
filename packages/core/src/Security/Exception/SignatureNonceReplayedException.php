<?php

declare(strict_types=1);

namespace Ucp\Sdk\Security\Exception;

/**
 * A signature carries a nonce this business has already seen.
 *
 * The signature itself verifies, so this is not `signature_invalid`. The signatures page lets a
 * verifier "re-challenge (HTTP 429) a signature that lacks or replays" a nonce (WBA §4.3–4.4): the
 * agent re-signs with a fresh nonce, and a retry of a state-changing request then reaches the
 * idempotency replay under the same `Idempotency-Key`.
 */
final class SignatureNonceReplayedException extends SecurityException
{
    public function ucpErrorCode(): string
    {
        return 'rate_limited';
    }

    public function httpStatus(): int
    {
        return 429;
    }
}
