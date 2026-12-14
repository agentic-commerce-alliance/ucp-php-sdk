<?php

declare(strict_types=1);

namespace Ucp\Sdk\Config;

use Ucp\Sdk\Internal\Config\ConfigAssert;

final class DiscoveryConfig
{
    /**
     * The floor the specification sets for how long a profile may be cached.
     */
    public const MIN_PROFILE_CACHE_MAX_AGE = 60;

    /**
     * @param int $profileCacheMaxAge             how long platforms may cache this business's profile; at least 60
     * @param int $platformProfileCacheTtl        upper bound on how long a platform's profile is cached here; at least 60
     * @param int $platformProfileCacheMaxEntries how many platform profiles are kept at once
     */
    public function __construct(
        public readonly int $profileCacheMaxAge = 300,
        public readonly int $platformProfileCacheTtl = 600,
        public readonly int $platformProfileCacheMaxEntries = 1000,
        public readonly DiscoveryBudget $budget = new DiscoveryBudget(),
        public readonly bool $developmentMode = false,
    ) {
        ConfigAssert::atLeast($profileCacheMaxAge, self::MIN_PROFILE_CACHE_MAX_AGE, 'DiscoveryConfig::$profileCacheMaxAge');
        ConfigAssert::atLeast($platformProfileCacheTtl, self::MIN_PROFILE_CACHE_MAX_AGE, 'DiscoveryConfig::$platformProfileCacheTtl');
        ConfigAssert::positive($platformProfileCacheMaxEntries, 'DiscoveryConfig::$platformProfileCacheMaxEntries');
    }
}
