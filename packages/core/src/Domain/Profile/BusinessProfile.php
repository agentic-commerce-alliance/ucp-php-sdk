<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Profile;

use Ucp\Sdk\Domain\Security\AgentKeyDirectory;

/**
 * What this business publishes at `/.well-known/ucp` (or at a versioned leaf URI).
 *
 * Each registry maps a reverse-domain name to the list of entries advertised under it. A leaf
 * profile, which describes exactly one protocol version, has an empty `$supportedVersions`.
 */
final class BusinessProfile
{
    /**
     * @param array<string, list<ProfileEntity>> $services
     * @param array<string, list<ProfileEntity>> $capabilities
     * @param array<string, list<ProfileEntity>> $paymentHandlers
     * @param array<string, string>              $supportedVersions version date to the URI of that version's leaf profile
     */
    public function __construct(
        public readonly string $version,
        public readonly array $services = [],
        public readonly array $capabilities = [],
        public readonly array $paymentHandlers = [],
        public readonly array $supportedVersions = [],
        public readonly AgentKeyDirectory $keys = new AgentKeyDirectory(''),
    ) {
    }
}
