<?php

declare(strict_types=1);

namespace Ucp\Sdk\Internal\Discovery;

use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Domain\Profile\BusinessProfile;
use Ucp\Sdk\Domain\Profile\PlatformProfile;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Protocol\ProfileWireCodecInterface;
use Ucp\Sdk\Service\AgentProfileFetcherInterface;

/**
 * Fetches a platform profile under the discovery rules and decodes it with the codec of the
 * negotiated protocol version.
 *
 * @internal
 */
final readonly class DefaultAgentProfileFetcher implements AgentProfileFetcherInterface
{
    public function __construct(private DiscoveryDocumentFetcher $documents)
    {
    }

    public function fetch(string $profileUri, RuntimeConfig $config, ProfileWireCodecInterface $codec): PlatformProfile
    {
        $profile = $codec->decode($this->documents->fetch($profileUri, $config));

        if (! $profile instanceof BusinessProfile) {
            throw new UcpProtocolException(ProtocolErrorCode::ProfileMalformed, 'The profile codec did not return a profile.');
        }

        return new PlatformProfile($profileUri, $profile->version, $profile->services, $profile->capabilities, $profile->paymentHandlers, $profile->keys);
    }
}
