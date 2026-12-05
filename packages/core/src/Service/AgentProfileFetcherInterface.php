<?php

declare(strict_types=1);

namespace Ucp\Sdk\Service;

use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Domain\Profile\PlatformProfile;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Protocol\ProfileWireCodecInterface;

/**
 * Fetches and decodes the platform profile named by a `UCP-Agent` header.
 */
interface AgentProfileFetcherInterface
{
    /**
     * @throws UcpProtocolException `invalid_profile_url`, `profile_not_trusted`, `profile_unreachable`,
     *                              `profile_malformed`, or `service_unavailable` (with a retry delay) while the discovery budget is spent
     */
    public function fetch(string $profileUri, RuntimeConfig $config, ProfileWireCodecInterface $codec): PlatformProfile;
}
