<?php

declare(strict_types=1);

namespace Ucp\Sdk\Internal\Profile;

use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Domain\Checkout\AvailablePaymentInstrument;
use Ucp\Sdk\Domain\Common\JsonObject;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Domain\Profile\BusinessProfile;
use Ucp\Sdk\Domain\Profile\ProfileEntity;
use Ucp\Sdk\Domain\Security\AgentKeyDirectory;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpCapability;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Kernel\Operation\OperationRegistry;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Protocol\ProtocolPackInterface;
use Ucp\Sdk\Provider\PaymentHandlerInterface;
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
final class DefaultProfileBuilder implements ProfileBuilderInterface
{
    private const SERVICE = 'dev.ucp.shopping';

    /**
     * The service that hosts the operations of the `dev.ucp.common.*` capabilities (today
     * `location.search` and `location.lookup`). Its pinned schemas exist for REST and MCP only.
     */
    private const COMMON_SERVICE = 'dev.ucp.common';

    private const COMMON_TRANSPORTS = [Transport::Rest, Transport::Mcp];

    private const SERVICE_SCHEMAS = [
        'rest' => 'rest.openapi.json',
        'mcp' => 'mcp.openrpc.json',
        'embedded' => 'embedded.openrpc.json',
    ];

    /**
     * @param iterable<PaymentHandlerInterface> $paymentHandlers the handlers this business accepts; each one's
     *                                                           descriptor becomes its `business_schema` entry
     */
    public function __construct(private readonly OperationRegistry $operations, private readonly iterable $paymentHandlers = [])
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

        $context = $this->profileContext($config, $pack, $base);

        return new BusinessProfile(
            $version->value,
            $this->serviceMap($config, $pack, $base),
            $this->capabilities($config, $pack, $context),
            $this->paymentHandlers($context),
            $supported,
            $keys,
        );
    }

    /**
     * The part of this version's profile that capability negotiation reads: the version and the
     * capabilities with their `extends`. It asks no payment handler and no configured module, so a
     * request pays for neither; {@see build()} is the document discovery serves.
     */
    public function negotiationProfile(RuntimeConfig $config, ProtocolPackInterface $pack): BusinessProfile
    {
        return new BusinessProfile($pack->version()->value, [], $this->capabilities($config, $pack, null));
    }

    /**
     * A profile is not built for a request, so payment handlers and configured capability modules
     * see a context for a `GET` of the profile itself: no cart, no buyer, no platform. A handler
     * that filters on checkout context does that on the checkout response, where the envelope
     * assembler asks it again.
     */
    private function profileContext(RuntimeConfig $config, ProtocolPackInterface $pack, string $base): RequestContext
    {
        $version = $pack->version();
        $path = $version === $config->protocol->primaryVersion ? '/.well-known/ucp' : '/.well-known/ucp/' . $version->value;

        return new RequestContext(
            Transport::Rest,
            new HttpRequest('GET', $base . $path),
            $config,
            'profile',
            $version,
            $pack,
        );
    }

    /**
     * Asks every handler for the descriptor it publishes in discovery.
     *
     * @return array<string, list<ProfileEntity>>
     */
    private function paymentHandlers(RequestContext $context): array
    {
        $entries = [];

        foreach ($this->paymentHandlers as $handler) {
            $descriptor = $handler->descriptor($context);

            if ($descriptor === null) {
                continue;
            }

            $entries[$descriptor->name][] = new ProfileEntity(
                $descriptor->name,
                $descriptor->version,
                $descriptor->id,
                $descriptor->spec,
                $descriptor->schema,
                $descriptor->config !== [] ? new JsonObject($descriptor->config) : null,
                members: $descriptor->availableInstruments !== [] ? ['available_instruments' => array_map(static fn (AvailablePaymentInstrument $instrument): array => $instrument->toWire(), $descriptor->availableInstruments)] : [],
            );
        }

        return $entries;
    }

    /**
     * @return array<string, list<ProfileEntity>>
     */
    private function serviceMap(RuntimeConfig $config, ProtocolPackInterface $pack, string $base): array
    {
        $map = [self::SERVICE => $this->services(self::SERVICE, $config->transport->enabled, $config, $pack, $base)];

        // A `dev.ucp.common.*` capability with operations (location search and lookup) tells a platform
        // where to call them through `services["dev.ucp.common"][transport=...].endpoint`; the pinned
        // common REST and MCP schemas both say so. Capabilities without operations of their own
        // (identity_linking, loyalty, payment.*) publish nothing here.
        if ($this->servesCommonOperations($config, $pack->version())) {
            $transports = array_values(array_filter(
                $config->transport->enabled,
                static fn (Transport $transport): bool => in_array($transport, self::COMMON_TRANSPORTS, true),
            ));

            if ($transports !== []) {
                $map[self::COMMON_SERVICE] = $this->services(self::COMMON_SERVICE, $transports, $config, $pack, $base);
            }
        }

        return $map;
    }

    private function servesCommonOperations(RuntimeConfig $config, UcpProtocolVersion $version): bool
    {
        foreach ($this->operations->servedDefinitions($version, $config->protocol->enabledCapabilities) as $definition) {
            if (str_starts_with($definition->capability, self::COMMON_SERVICE . '.')) {
                return true;
            }
        }

        return false;
    }

    /**
     * The service schemas live in a folder named after the last segment of the service id
     * (`dev.ucp.shopping` → `services/shopping/`, `dev.ucp.common` → `services/common/`).
     *
     * @param list<Transport> $transports
     *
     * @return list<ProfileEntity>
     */
    private function services(string $service, array $transports, RuntimeConfig $config, ProtocolPackInterface $pack, string $base): array
    {
        $version = $pack->version();
        $spec = $pack->spec()->specUrl;
        $schemaFolder = substr($service, strrpos($service, '.') + 1);
        $services = [];

        foreach ($transports as $transport) {
            $endpoint = $config->transport->endpointFor($transport, $version) ?? $this->defaultEndpoint($transport, $base, $config, $pack);
            $schema = isset(self::SERVICE_SCHEMAS[$transport->value])
                ? sprintf('https://ucp.dev/%s/services/%s/%s', $version->value, $schemaFolder, self::SERVICE_SCHEMAS[$transport->value])
                : null;

            $services[] = new ProfileEntity(
                $service,
                $version->value,
                null,
                $spec,
                $schema,
                $transport === Transport::Embedded ? $this->embeddedConfig($config) : null,
                [],
                array_filter(['transport' => $transport->value, 'endpoint' => $endpoint], static fn (?string $value): bool => $value !== null),
            );
        }

        return $services;
    }

    /**
     * The embedded service's `config` (`transports/embedded_config.json`). At service level,
     * `delegate` declares the delegations the business can allow; each cart or checkout response
     * confirms the ones of its own session.
     */
    private function embeddedConfig(RuntimeConfig $config): JsonObject
    {
        $delegations = $config->transport->embeddedDelegations;

        return $delegations === [] ? JsonObject::empty() : new JsonObject(['delegate' => $delegations]);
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
    private function capabilities(RuntimeConfig $config, ProtocolPackInterface $pack, ?RequestContext $context): array
    {
        $version = $pack->version();
        $capabilities = [];

        foreach ($this->servedCapabilityIds($config, $version) as $id) {
            $known = UcpCapability::tryFrom($id);
            $name = $known !== null ? $pack->mapCapabilityName($known) : $id;
            $facts = CapabilityCatalog::describe($name, $version, $config->protocol->fulfillmentOnCatalog);
            $capabilityConfig = $context !== null ? $this->operations->capabilityConfig($id, $context) : null;

            $capabilities[$name][] = new ProfileEntity(
                $name,
                $version->value,
                null,
                $facts['spec'],
                $facts['schema'],
                $capabilityConfig !== null ? new JsonObject($capabilityConfig) : null,
                $facts['extends'],
            );
        }

        ksort($capabilities);

        return $capabilities;
    }

    /**
     * AP2 is opt-in (`security.ap2_enabled`): a registered AP2 module alone does not advertise it.
     *
     * @return list<string>
     */
    private function servedCapabilityIds(RuntimeConfig $config, UcpProtocolVersion $version): array
    {
        $ids = $this->operations->servedCapabilityIds($version, $config->protocol->enabledCapabilities);
        if ($config->security->ap2Enabled) {
            return $ids;
        }

        return array_values(array_filter($ids, static fn (string $id): bool => $id !== UcpCapability::PaymentAp2Mandate->value));
    }
}
