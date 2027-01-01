<?php

declare(strict_types=1);

namespace Ucp\Sdk\Config;

use Ucp\Sdk\Internal\Config\ConfigAssert;

final class WebhookConfig
{
    /**
     * @param int $maxResponseBodyBytes how much of a receiver's response body is kept; larger bodies are discarded
     * @param int $maxRetries           redeliveries after the first attempt; 0 disables retrying
     */
    public function __construct(
        public readonly int $timeoutSeconds = 10,
        public readonly int $maxResponseBodyBytes = 262144,
        public readonly int $maxRetries = 3,
    ) {
        ConfigAssert::positive($timeoutSeconds, 'WebhookConfig::$timeoutSeconds');
        ConfigAssert::positive($maxResponseBodyBytes, 'WebhookConfig::$maxResponseBodyBytes');
        ConfigAssert::atLeast($maxRetries, 0, 'WebhookConfig::$maxRetries');
    }
}
