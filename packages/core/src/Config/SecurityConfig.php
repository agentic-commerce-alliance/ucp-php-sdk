<?php

declare(strict_types=1);

namespace Ucp\Sdk\Config;

use Ucp\Sdk\Enum\PlatformPolicy;
use Ucp\Sdk\Enum\SignaturePolicy;
use Ucp\Sdk\Internal\Config\ConfigAssert;

final class SecurityConfig
{
    /**
     * @param list<string> $allowedProfileHosts hosts whose platform profiles are served without discovery
     * @param list<string> $allowedAgentDomains domains or origins agents may call from
     */
    public function __construct(
        public readonly SignaturePolicy $signaturePolicy = SignaturePolicy::Log,
        public readonly bool $responseSigningEnabled = false,
        public readonly int $signatureMaxLifetimeSeconds = 300,
        public readonly PlatformPolicy $platformPolicy = PlatformPolicy::Listed,
        public readonly array $allowedProfileHosts = [],
        public readonly array $allowedAgentDomains = [],
        public readonly int $maxRequestBodyBytes = 262144,
        public readonly bool $ap2Enabled = false,
    ) {
        ConfigAssert::positive($signatureMaxLifetimeSeconds, 'SecurityConfig::$signatureMaxLifetimeSeconds');
        ConfigAssert::positive($maxRequestBodyBytes, 'SecurityConfig::$maxRequestBodyBytes');
        ConfigAssert::listOfNonEmptyStrings($allowedProfileHosts, 'SecurityConfig::$allowedProfileHosts');
        ConfigAssert::listOfNonEmptyStrings($allowedAgentDomains, 'SecurityConfig::$allowedAgentDomains');
    }
}
