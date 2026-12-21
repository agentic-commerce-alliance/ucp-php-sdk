<?php

declare(strict_types=1);

namespace Ucp\Sdk\Repository\Record;

/**
 * What storage remembers about one idempotency key.
 *
 * `$responseBody` holds the exact JSON bytes that went on the wire, never a decoded and
 * re-encoded copy: `{}` and `[]` are the same PHP value, and a replay has to be the response that
 * was sent.
 */
final class IdempotencyRecord
{
    /**
     * @param string|null $responseBody raw response bytes; null while in flight, or when the response
     *                                  was too large to keep (then `$replayable` is false)
     */
    public function __construct(
        public readonly IdempotencyKey $key,
        public readonly string $fingerprint,
        public readonly IdempotencyStatus $status,
        public readonly ?int $statusCode = null,
        public readonly ?string $responseBody = null,
        public readonly bool $replayable = true,
    ) {
    }

    public function isInFlight(): bool
    {
        return $this->status === IdempotencyStatus::InFlight;
    }
}
