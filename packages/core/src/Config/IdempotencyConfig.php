<?php

declare(strict_types=1);

namespace Ucp\Sdk\Config;

use Ucp\Sdk\Internal\Config\ConfigAssert;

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
}
