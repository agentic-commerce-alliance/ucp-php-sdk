<?php

declare(strict_types=1);

namespace Ucp\Sdk\Config;

use Ucp\Sdk\Internal\Config\ConfigAssert;

final readonly class IdempotencyConfig
{
    public function __construct(
        public bool $required = false,
        public int $ttlSeconds = 86400,
        public int $maxStoredResponseBytes = 262144,
    ) {
        ConfigAssert::positive($ttlSeconds, 'IdempotencyConfig::$ttlSeconds');
        ConfigAssert::positive($maxStoredResponseBytes, 'IdempotencyConfig::$maxStoredResponseBytes');
    }
}
