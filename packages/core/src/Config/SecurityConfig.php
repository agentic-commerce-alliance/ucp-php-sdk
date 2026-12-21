<?php

declare(strict_types=1);

namespace Ucp\Sdk\Config;

use Ucp\Sdk\Enum\PlatformPolicy;
use Ucp\Sdk\Enum\SignaturePolicy;
use Ucp\Sdk\Internal\Config\ConfigAssert;

/**
 * Immutable. Each `with*()` returns a copy with one field replaced and validates it as the constructor does.
 */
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

    public function withSignaturePolicy(SignaturePolicy $signaturePolicy): self
    {
        return new self(
            signaturePolicy: $signaturePolicy,
            responseSigningEnabled: $this->responseSigningEnabled,
            signatureMaxLifetimeSeconds: $this->signatureMaxLifetimeSeconds,
            platformPolicy: $this->platformPolicy,
            allowedProfileHosts: $this->allowedProfileHosts,
            allowedAgentDomains: $this->allowedAgentDomains,
            maxRequestBodyBytes: $this->maxRequestBodyBytes,
            ap2Enabled: $this->ap2Enabled,
        );
    }

    public function withResponseSigningEnabled(bool $responseSigningEnabled): self
    {
        return new self(
            signaturePolicy: $this->signaturePolicy,
            responseSigningEnabled: $responseSigningEnabled,
            signatureMaxLifetimeSeconds: $this->signatureMaxLifetimeSeconds,
            platformPolicy: $this->platformPolicy,
            allowedProfileHosts: $this->allowedProfileHosts,
            allowedAgentDomains: $this->allowedAgentDomains,
            maxRequestBodyBytes: $this->maxRequestBodyBytes,
            ap2Enabled: $this->ap2Enabled,
        );
    }

    public function withSignatureMaxLifetimeSeconds(int $signatureMaxLifetimeSeconds): self
    {
        return new self(
            signaturePolicy: $this->signaturePolicy,
            responseSigningEnabled: $this->responseSigningEnabled,
            signatureMaxLifetimeSeconds: $signatureMaxLifetimeSeconds,
            platformPolicy: $this->platformPolicy,
            allowedProfileHosts: $this->allowedProfileHosts,
            allowedAgentDomains: $this->allowedAgentDomains,
            maxRequestBodyBytes: $this->maxRequestBodyBytes,
            ap2Enabled: $this->ap2Enabled,
        );
    }

    public function withPlatformPolicy(PlatformPolicy $platformPolicy): self
    {
        return new self(
            signaturePolicy: $this->signaturePolicy,
            responseSigningEnabled: $this->responseSigningEnabled,
            signatureMaxLifetimeSeconds: $this->signatureMaxLifetimeSeconds,
            platformPolicy: $platformPolicy,
            allowedProfileHosts: $this->allowedProfileHosts,
            allowedAgentDomains: $this->allowedAgentDomains,
            maxRequestBodyBytes: $this->maxRequestBodyBytes,
            ap2Enabled: $this->ap2Enabled,
        );
    }

    /**
     * @param list<string> $allowedProfileHosts
     */
    public function withAllowedProfileHosts(array $allowedProfileHosts): self
    {
        return new self(
            signaturePolicy: $this->signaturePolicy,
            responseSigningEnabled: $this->responseSigningEnabled,
            signatureMaxLifetimeSeconds: $this->signatureMaxLifetimeSeconds,
            platformPolicy: $this->platformPolicy,
            allowedProfileHosts: $allowedProfileHosts,
            allowedAgentDomains: $this->allowedAgentDomains,
            maxRequestBodyBytes: $this->maxRequestBodyBytes,
            ap2Enabled: $this->ap2Enabled,
        );
    }

    /**
     * @param list<string> $allowedAgentDomains
     */
    public function withAllowedAgentDomains(array $allowedAgentDomains): self
    {
        return new self(
            signaturePolicy: $this->signaturePolicy,
            responseSigningEnabled: $this->responseSigningEnabled,
            signatureMaxLifetimeSeconds: $this->signatureMaxLifetimeSeconds,
            platformPolicy: $this->platformPolicy,
            allowedProfileHosts: $this->allowedProfileHosts,
            allowedAgentDomains: $allowedAgentDomains,
            maxRequestBodyBytes: $this->maxRequestBodyBytes,
            ap2Enabled: $this->ap2Enabled,
        );
    }

    public function withMaxRequestBodyBytes(int $maxRequestBodyBytes): self
    {
        return new self(
            signaturePolicy: $this->signaturePolicy,
            responseSigningEnabled: $this->responseSigningEnabled,
            signatureMaxLifetimeSeconds: $this->signatureMaxLifetimeSeconds,
            platformPolicy: $this->platformPolicy,
            allowedProfileHosts: $this->allowedProfileHosts,
            allowedAgentDomains: $this->allowedAgentDomains,
            maxRequestBodyBytes: $maxRequestBodyBytes,
            ap2Enabled: $this->ap2Enabled,
        );
    }

    public function withAp2Enabled(bool $ap2Enabled): self
    {
        return new self(
            signaturePolicy: $this->signaturePolicy,
            responseSigningEnabled: $this->responseSigningEnabled,
            signatureMaxLifetimeSeconds: $this->signatureMaxLifetimeSeconds,
            platformPolicy: $this->platformPolicy,
            allowedProfileHosts: $this->allowedProfileHosts,
            allowedAgentDomains: $this->allowedAgentDomains,
            maxRequestBodyBytes: $this->maxRequestBodyBytes,
            ap2Enabled: $ap2Enabled,
        );
    }
}
