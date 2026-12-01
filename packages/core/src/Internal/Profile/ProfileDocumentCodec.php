<?php

declare(strict_types=1);

namespace Ucp\Sdk\Internal\Profile;

use Ucp\Sdk\Domain\Common\JsonObject;
use Ucp\Sdk\Domain\Profile\BusinessProfile;
use Ucp\Sdk\Domain\Profile\ProfileEntity;
use Ucp\Sdk\Domain\Security\AgentKeyDirectory;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Protocol\ProfileWireCodecInterface;

/**
 * The profile document shape both protocol versions share: a `ucp` object holding `version` and
 * the `services`, `capabilities` and `payment_handlers` registries, next to a JWK array.
 *
 * What differs per version is injected: the member the keys live under (`keys` in 2026-08-25,
 * `signing_keys` in 2026-04-08) and whether `schema` URLs are bound to the entity's namespace.
 *
 * Decoding is tolerant by design. An entry that is malformed, or whose `schema` URL does not
 * belong to its namespace, is left out and the rest of the profile is kept: the spec has the
 * receiver exclude such an entity, not reject the document.
 */
final class ProfileDocumentCodec implements ProfileWireCodecInterface
{
    public function __construct(
        private readonly string $keysField,
        private readonly bool $bindSchemaAuthority,
        private readonly bool $bindSpecAuthority = false,
        private readonly bool $bindCapabilitiesOnly = false,
    ) {
    }

    public function decode(array $document): object
    {
        $ucp = $document['ucp'] ?? null;

        if (! is_array($ucp) || ! is_string($ucp['version'] ?? null) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $ucp['version']) !== 1) {
            throw new UcpProtocolException(ProtocolErrorCode::ProfileMalformed, 'The profile has no "ucp.version".');
        }

        $supported = [];

        foreach (is_array($ucp['supported_versions'] ?? null) ? $ucp['supported_versions'] : [] as $version => $uri) {
            if (is_string($uri) && $uri !== '') {
                $supported[(string) $version] = $uri;
            }
        }

        return new BusinessProfile(
            $ucp['version'],
            $this->decodeRegistry($ucp['services'] ?? null, ! $this->bindCapabilitiesOnly),
            $this->decodeRegistry($ucp['capabilities'] ?? null, true),
            $this->decodeRegistry($ucp['payment_handlers'] ?? null, ! $this->bindCapabilitiesOnly),
            $supported,
            AgentKeyDirectory::fromArray('', ['keys' => $document[$this->keysField] ?? $document['keys'] ?? []]),
        );
    }

    public function encode(object $profile): array
    {
        if (! $profile instanceof BusinessProfile) {
            throw new \InvalidArgumentException(sprintf('Only a %s can be encoded as a profile document.', BusinessProfile::class));
        }

        $ucp = [
            'version' => $profile->version,
            'services' => $this->encodeRegistry($profile->services),
            'capabilities' => $this->encodeRegistry($profile->capabilities),
            'payment_handlers' => $this->encodeRegistry($profile->paymentHandlers),
        ];

        if ($profile->supportedVersions !== []) {
            $ucp['supported_versions'] = new JsonObject($profile->supportedVersions);
        }

        $document = ['ucp' => $ucp];

        if ($profile->keys->keys !== []) {
            $document[$this->keysField] = $profile->keys->toArray()['keys'];
        }

        return $document;
    }

    /**
     * The spec's namespace-binding rule for a `schema` URL (overview, "Namespace Governance"):
     * https, no userinfo, a non-IP host of at least two labels, and the entity name equal to the
     * reversed host or a dotted descendant of it. No Public Suffix List is involved.
     */
    public static function schemaBelongsToNamespace(string $name, string $schemaUrl): bool
    {
        $parts = parse_url($schemaUrl);

        if (! is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https' || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        $host = strtolower(rtrim((string) ($parts['host'] ?? ''), '.'));

        if ($host === '' || filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) !== false || str_starts_with($host, '[')) {
            return false;
        }

        $labels = explode('.', $host);

        if (count($labels) < 2 || in_array('', $labels, true)) {
            return false;
        }

        $prefix = implode('.', array_reverse($labels));

        return $name === $prefix || str_starts_with($name, $prefix . '.');
    }

    /**
     * @return array<string, list<ProfileEntity>>
     */
    private function decodeRegistry(mixed $registry, bool $bind): array
    {
        $decoded = [];

        foreach (is_array($registry) ? $registry : [] as $name => $entries) {
            if (! is_array($entries) || ! array_is_list($entries)) {
                continue;
            }

            foreach ($entries as $entry) {
                $entity = is_array($entry) ? $this->decodeEntity((string) $name, self::stringKeys($entry), $bind) : null;

                if ($entity !== null) {
                    $decoded[(string) $name][] = $entity;
                }
            }
        }

        return $decoded;
    }

    /**
     * JSON object members decode with integer keys when they look like integers.
     *
     * @param array<array-key, mixed> $members
     *
     * @return array<string, mixed>
     */
    public static function stringKeys(array $members): array
    {
        $keyed = [];

        foreach ($members as $key => $value) {
            $keyed[(string) $key] = $value;
        }

        return $keyed;
    }

    /**
     * @param array<string, mixed> $entry
     * @param bool                $bind  whether this registry's entities are bound to their namespace
     */
    private function decodeEntity(string $name, array $entry, bool $bind): ?ProfileEntity
    {
        $version = $entry['version'] ?? null;

        if ($name === '' || ! is_string($version) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $version) !== 1) {
            return null;
        }

        $schema = $this->optionalString($entry, 'schema');
        $spec = $this->optionalString($entry, 'spec');

        if ($bind && ! $this->withinAuthority($name, $schema, $spec)) {
            return null;
        }

        $config = $entry['config'] ?? null;
        $known = ['version', 'id', 'spec', 'schema', 'config', 'extends'];

        return new ProfileEntity(
            $name,
            $version,
            $this->optionalString($entry, 'id'),
            $spec,
            $schema,
            is_array($config) ? new JsonObject($config === [] || ! array_is_list($config) ? $config : []) : null,
            $this->extendsList($entry['extends'] ?? []),
            array_diff_key($entry, array_flip($known)),
        );
    }

    /**
     * Whether `schema`, and on versions that bind it `spec`, sit under the entity's namespace.
     * 2026-04-08 binds the origin of `spec` as well as `schema`; 2026-08-25 binds `schema` only.
     */
    private function withinAuthority(string $name, ?string $schema, ?string $spec): bool
    {
        if ($this->bindSchemaAuthority && $schema !== null && ! self::schemaBelongsToNamespace($name, $schema)) {
            return false;
        }

        return ! $this->bindSpecAuthority || $spec === null || self::schemaBelongsToNamespace($name, $spec);
    }

    /**
     * @return list<string>
     */
    private function extendsList(mixed $extends): array
    {
        if (is_string($extends)) {
            return [$extends];
        }

        return array_values(array_filter(is_array($extends) ? $extends : [], 'is_string'));
    }

    /**
     * @param array<string, mixed> $entry
     */
    private function optionalString(array $entry, string $member): ?string
    {
        $value = $entry[$member] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * @param array<string, list<ProfileEntity>> $registry
     */
    private function encodeRegistry(array $registry): JsonObject
    {
        $encoded = [];

        foreach ($registry as $name => $entities) {
            $encoded[$name] = array_map(static fn (ProfileEntity $entity): array => $entity->toArray(), $entities);
        }

        return new JsonObject($encoded);
    }
}
