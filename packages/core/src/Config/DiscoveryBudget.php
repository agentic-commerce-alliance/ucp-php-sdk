<?php

declare(strict_types=1);

namespace Ucp\Sdk\Config;

use Ucp\Sdk\Internal\Config\ConfigAssert;

/**
 * The fixed footprint for fetching the profiles of platforms that are not pre-approved: how many
 * fetches fit in a window across all origins, and how long a failing origin is left alone.
 */
final class DiscoveryBudget
{
    public function __construct(
        public readonly int $maxFetchesPerWindow = 60,
        public readonly int $windowSeconds = 60,
        public readonly int $backoffBaseSeconds = 30,
        public readonly int $backoffMaxSeconds = 3600,
    ) {
        ConfigAssert::positive($maxFetchesPerWindow, 'DiscoveryBudget::$maxFetchesPerWindow');
        ConfigAssert::positive($windowSeconds, 'DiscoveryBudget::$windowSeconds');
        ConfigAssert::positive($backoffBaseSeconds, 'DiscoveryBudget::$backoffBaseSeconds');
        ConfigAssert::positive($backoffMaxSeconds, 'DiscoveryBudget::$backoffMaxSeconds');

        if ($backoffBaseSeconds > $backoffMaxSeconds) {
            throw new \InvalidArgumentException('DiscoveryBudget::$backoffBaseSeconds must not exceed $backoffMaxSeconds.');
        }
    }
}
