<?php

declare(strict_types=1);

namespace Ucp\Sdk\Repository\Record;

/**
 * The scope an idempotency key is unique within, minus the tenant: one agent profile, one
 * operation, one client-chosen key. The same key sent by another platform or for another
 * operation is a different request (#223).
 */
final class IdempotencyKey
{
    /**
     * @param string $agentProfileHash stable hash of the calling agent's profile URI
     */
    public function __construct(
        public readonly string $agentProfileHash,
        public readonly string $operation,
        public readonly string $key,
    ) {
        if ($agentProfileHash === '' || $operation === '' || $key === '') {
            throw new \InvalidArgumentException('An idempotency key needs an agent profile hash, an operation and a key.');
        }
    }
}
