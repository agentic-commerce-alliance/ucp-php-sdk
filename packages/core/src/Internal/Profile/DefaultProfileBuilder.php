<?php

declare(strict_types=1);

namespace Ucp\Sdk\Internal\Profile;

use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Domain\Common\JsonObject;
use Ucp\Sdk\Domain\Profile\BusinessProfile;
use Ucp\Sdk\Domain\Profile\ProfileEntity;
use Ucp\Sdk\Domain\Security\AgentKeyDirectory;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpCapability;
use Ucp\Sdk\Kernel\Operation\OperationRegistry;
use Ucp\Sdk\Protocol\ProtocolPackInterface;
use Ucp\Sdk\Service\ProfileBuilderInterface;

/**
 * Builds a leaf profile for one protocol version from what the runtime already knows: the
 * registered capability modules, the enabled transports and their endpoints, and the enabled
 * versions.
 *
 * The primary version's profile also carries `supported_versions`, pointing at the leaf profile
 * of every other version this business serves. A leaf profile describes exactly one version and
 * never carries it.
 */
final readonly class DefaultProfileBuilder implements ProfileBuilderInterface
{
    private const SERVICE = 'dev.ucp.shopping';

    private const SERVICE_SCHEMAS = [
        'rest' => 'rest.openapi.json',
        'mcp' => 'mcp.openrpc.json',
        'embedded' => 'embedded.openrpc.json',
    ];

    /**
     * @param array<string, list<ProfileEntity>> $paymentHandlers the handlers this business advertises; supplied by the host integration
     */
    public function __construct(private OperationRegistry $operations, private array $paymentHandlers = [])
    {
    }

    public function build(RuntimeConfig $config, ProtocolPackInterface $pack, AgentKeyDirectory $keys = new AgentKeyDirectory('')): BusinessProfile
    {
        $version = $pack->version();
        $protocol = $config->protocol;
        $base = rtrim($protocol->baseUri, '/');

        $supported = [];

        if ($version === $protocol->primaryVersion) {
            foreach ($protocol->enabledVersions as $other) {
                if ($other !== $version) {
                    $supported[$other->value] = sprintf('%s/.well-known/ucp/%s', $base, $other->value);
                }
            }

            $supported += $protocol->externalSupportedVersions;
            ksort($supported);
        }

        return new BusinessProfile(
            $version->value,
            [self::SERVICE => $this->services($config, $pack, $base)],
            $this->capabilities($config, $pack),
            $this->paymentHandlers,
            $supported,
            $keys,
        );
    }

    /**
     * @return list<ProfileEntity>
     */
    private function services(RuntimeConfig $config, ProtocolPackInterface $pack, string $base): array
    {
        $version = $pack->version();
        $spec = $pack->spec()->specUrl;
        $services = [];

        foreach ($config->transport->enabled as $transport) {
            $endpoint = $config->transport->endpoints[$transport->value] ?? $this->defaultEndpoint($transport, $base, $config, $pack);
            $schema = isset(self::SERVICE_SCHEMAS[$transport->value])
                ? sprintf('https://ucp.dev/%s/services/shopping/%s', $version->value, self::SERVICE_SCHEMAS[$transport->value])
                : null;

            $services[] = new ProfileEntity(
                self::SERVICE,
                $version->value,
                null,
                $spec,
                $schema,
                $transport === Transport::Embedded ? JsonObject::empty() : null,
                [],
                array_filter(['transport' => $transport->value, 'endpoint' => $endpoint], static fn (?string $value): bool => $value !== null),
            );
        }

        return $services;
    }

    private function defaultEndpoint(Transport $transport, string $base, RuntimeConfig $config, ProtocolPackInterface $pack): ?string
    {
        $isPrimary = $pack->version() === $config->protocol->primaryVersion;
        $versioned = $isPrimary ? '' : '/' . $pack->version()->value;

        return match ($transport) {
            Transport::Rest => $base . '/ucp' . $versioned . '/v1',
            Transport::A2a => $isPrimary ? $base . '/.well-known/agent-card.json' : $base . '/ucp' . $versioned . '/agent-card.json',
            // The MCP endpoint is mandatory configuration and an embedded service has none.
            Transport::Mcp, Transport::Embedded => null,
        };
    }

    /**
     * @return array<string, list<ProfileEntity>>
     */
    private function capabilities(RuntimeConfig $config, ProtocolPackInterface $pack): array
    {
        $version = $pack->version();
        $enabled = $config->protocol->enabledCapabilities;
        $capabilities = [];

        foreach ($this->operations->capabilityIds() as $id) {
            if ($enabled !== [] && ! in_array($id, $enabled, true)) {
                continue;
            }

            if ($version === \Ucp\Sdk\Enum\UcpProtocolVersion::V20260408 && in_array($id, [UcpCapability::LocationSearch->value, UcpCapability::LocationLookup->value], true)) {
                continue;
            }

            $known = UcpCapability::tryFrom($id);
            $name = $known !== null ? $pack->mapCapabilityName($known) : $id;
            $facts = CapabilityCatalog::describe($name, $version);

            $capabilities[$name][] = new ProfileEntity($name, $version->value, null, $facts['spec'], $facts['schema'], null, $facts['extends']);
        }

        ksort($capabilities);

        return $capabilities;
    }
}
