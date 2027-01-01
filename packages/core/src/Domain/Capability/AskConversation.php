<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Capability;

/**
 * A business-issued conversation that later questions can continue. The id is opaque and carries
 * context, not authority: it never widens what the current caller may access.
 */
final class AskConversation
{
    /**
     * @param string|null $expiresAt RFC 3339 timestamp after which the conversation may be unavailable
     */
    public function __construct(
        public readonly string $id,
        public readonly ?string $expiresAt = null,
    ) {
        if ($id === '') {
            throw new \InvalidArgumentException('A conversation needs an id.');
        }
    }
}
