<?php

declare(strict_types=1);

namespace Ucp\Sdk\Config;

use Ucp\Sdk\Internal\Config\ConfigAssert;

/**
 * Immutable. Each `with*()` returns a copy with one field replaced and validates it as the constructor does.
 */
final class IdempotencyConfig
{
    public function __construct(
        public readonly bool $required = false,
        public readonly int $ttlSeconds = 86400,
        public readonly int $maxStoredResponseBytes = 262144,
    ) {
        ConfigAssert::positive($ttlSeconds, 'IdempotencyConfig::$ttlSeconds');
        ConfigAssert::positive($maxStoredResponseBytes, 'IdempotencyConfig::$maxStoredResponseBytes');
    }

    public function withRequired(bool $required): self
    {
        return new self(
            required: $required,
            ttlSeconds: $this->ttlSeconds,
            maxStoredResponseBytes: $this->maxStoredResponseBytes,
        );
    }

    public function withTtlSeconds(int $ttlSeconds): self
    {
        return new self(
            required: $this->required,
            ttlSeconds: $ttlSeconds,
            maxStoredResponseBytes: $this->maxStoredResponseBytes,
        );
    }

    public function withMaxStoredResponseBytes(int $maxStoredResponseBytes): self
    {
        return new self(
            required: $this->required,
            ttlSeconds: $this->ttlSeconds,
            maxStoredResponseBytes: $maxStoredResponseBytes,
        );
    }
}
