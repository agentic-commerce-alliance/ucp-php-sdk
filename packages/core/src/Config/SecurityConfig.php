<?php

declare(strict_types=1);

namespace Ucp\Sdk\Config;

use Ucp\Sdk\Enum\PlatformPolicy;
use Ucp\Sdk\Enum\SignaturePolicy;
use Ucp\Sdk\Internal\Config\ConfigAssert;

final readonly class SecurityConfig
{
    /**
     * @param list<string> $allowedProfileHosts hosts whose platform profiles are served without discovery
     * @param list<string> $allowedAgentDomains domains or origins agents may call from
     */
    public function __construct(
        public SignaturePolicy $signaturePolicy = SignaturePolicy::Log,
        public bool $responseSigningEnabled = false,
        public int $signatureMaxLifetimeSeconds = 300,
        public PlatformPolicy $platformPolicy = PlatformPolicy::Listed,
        public array $allowedProfileHosts = [],
        public array $allowedAgentDomains = [],
        public int $maxRequestBodyBytes = 262144,
        public bool $ap2Enabled = false,
    ) {
        ConfigAssert::positive($signatureMaxLifetimeSeconds, 'SecurityConfig::$signatureMaxLifetimeSeconds');
        ConfigAssert::positive($maxRequestBodyBytes, 'SecurityConfig::$maxRequestBodyBytes');
        ConfigAssert::listOfNonEmptyStrings($allowedProfileHosts, 'SecurityConfig::$allowedProfileHosts');
        ConfigAssert::listOfNonEmptyStrings($allowedAgentDomains, 'SecurityConfig::$allowedAgentDomains');
    }
}
