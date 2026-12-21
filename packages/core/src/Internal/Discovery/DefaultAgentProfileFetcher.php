<?php

declare(strict_types=1);

namespace Ucp\Sdk\Internal\Discovery;

use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Domain\Profile\BusinessProfile;
use Ucp\Sdk\Domain\Profile\PlatformProfile;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Internal\Profile\ProfileDocumentCodec;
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
final class DefaultAgentProfileFetcher implements AgentProfileFetcherInterface
{
    /**
     * The nesting limit {@see DiscoveryDocumentFetcher} enforces on the body. Both decodes here use
     * it, so the object decode the schema validator needs cannot fail on a document that passed.
     */
    private const MAX_JSON_DEPTH = 64;

    public function __construct(
        private readonly DiscoveryDocumentFetcher $documents,
        private readonly ?SchemaValidatorInterface $schemaValidator = null,
    ) {
    }

    public function fetch(string $profileUri, RuntimeConfig $config, ProfileWireCodecInterface $codec): PlatformProfile
    {
        $rawJson = $this->documents->fetchPayload($profileUri, $config);
        $decoded = json_decode($rawJson, true, self::MAX_JSON_DEPTH, \JSON_THROW_ON_ERROR);
        $document = is_array($decoded) ? ProfileDocumentCodec::stringKeys($decoded) : [];
        $this->validateDocument($rawJson, $document);
        $profile = $codec->decode($document);

        if (! $profile instanceof BusinessProfile) {
            throw new UcpProtocolException(ProtocolErrorCode::ProfileMalformed, 'The profile codec did not return a profile.');
        }

        return new PlatformProfile($profileUri, $profile->version, $profile->services, $profile->capabilities, $profile->paymentHandlers, $profile->keys);
    }

    /**
     * @param array<string, mixed> $document
     */
    private function validateDocument(string $rawJson, array $document): void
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

        $payload = json_decode($rawJson, false, self::MAX_JSON_DEPTH, \JSON_THROW_ON_ERROR);
        $violations = $this->schemaValidator->validate($version, new SchemaReference($path, SchemaDirection::Response), $payload);

        if ($violations !== []) {
            $details = array_map(static fn ($violation): array => ['path' => $violation->path, 'content' => $violation->message], $violations);

            throw new UcpProtocolException(ProtocolErrorCode::ProfileMalformed, 'The platform profile violates the UCP profile schema.', null, null, $details);
        }
    }
}
