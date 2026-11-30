<?php

declare(strict_types=1);

namespace Ucp\Sdk\Internal\Discovery;

use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Domain\Profile\BusinessProfile;
use Ucp\Sdk\Domain\Profile\PlatformProfile;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Protocol\ProfileWireCodecInterface;
use Ucp\Sdk\Protocol\SchemaDirection;
use Ucp\Sdk\Protocol\SchemaReference;
use Ucp\Sdk\Service\AgentProfileFetcherInterface;
use Ucp\Sdk\Service\SchemaValidatorInterface;

/**
 * Fetches a platform profile under the discovery rules, optionally validates it against the
 * version's pinned profile schema, and decodes it with the codec of the negotiated version.
 *
 * @internal
 */
final readonly class DefaultAgentProfileFetcher implements AgentProfileFetcherInterface
{
    public function __construct(
        private DiscoveryDocumentFetcher $documents,
        private ?SchemaValidatorInterface $schemaValidator = null,
    ) {
    }

    public function fetch(string $profileUri, RuntimeConfig $config, ProfileWireCodecInterface $codec): PlatformProfile
    {
        $document = $this->documents->fetch($profileUri, $config);
        $this->validateDocument($document);
        $profile = $codec->decode($document);

        if (! $profile instanceof BusinessProfile) {
            throw new UcpProtocolException(ProtocolErrorCode::ProfileMalformed, 'The profile codec did not return a profile.');
        }

        return new PlatformProfile($profileUri, $profile->version, $profile->services, $profile->capabilities, $profile->paymentHandlers, $profile->keys);
    }

    /**
     * @param array<string, mixed> $document
     */
    private function validateDocument(array $document): void
    {
        if ($this->schemaValidator === null) {
            return;
        }

        $rawVersion = is_array($document['ucp'] ?? null) ? ($document['ucp']['version'] ?? null) : null;
        $version = is_string($rawVersion) ? UcpProtocolVersion::tryFrom($rawVersion) : null;

        if ($version === null) {
            return;
        }

        $path = $version === UcpProtocolVersion::V20260408
            ? 'discovery/profile.json#/$defs/platform_profile'
            : 'profile.json#/$defs/platform_schema';

        $violations = $this->schemaValidator->validate($version, new SchemaReference($path, SchemaDirection::Request), $document);

        if ($violations !== []) {
            $details = array_map(static fn ($violation): array => ['path' => $violation->path, 'content' => $violation->message], $violations);

            throw new UcpProtocolException(ProtocolErrorCode::ProfileMalformed, 'The platform profile violates the UCP profile schema.', null, null, $details);
        }
    }
}
