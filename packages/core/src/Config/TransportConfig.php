<?php

declare(strict_types=1);

namespace Ucp\Sdk\Config;

use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Internal\Config\ConfigAssert;

/**
 * Which transports answer. REST is the baseline; the others are opt-in.
 *
 * Immutable. Each `with*()` returns a copy with one field replaced and validates it as the constructor
 * does. `withEnabled()` also takes the endpoints, because MCP is enabled only with its endpoint.
 */
final class TransportConfig
{
    /**
     * @var list<Transport>
     */
    public readonly array $enabled;

    /**
     * @param list<Transport>                       $enabled
     * @param array<string, string>                 $endpoints              explicit endpoint per transport value, for transports this SDK does not host itself (MCP)
     * @param list<string>                          $allowedEmbeddedOrigins origins allowed to read the embedded pages through CORS, and to frame
     *                                                                       them unless `$embeddedFrameAncestors` is set
     * @param array<string, array<string, string>>  $versionEndpoints       protocol version value => transport value => endpoint, for a version
     *                                                                       whose profile must advertise another endpoint than `$endpoints`
     * @param list<string>                          $embeddedFrameAncestors origins allowed to frame the embedded pages, rendered into the
     *                                                                       `frame-ancestors` CSP next to `'self'`; empty falls back to
     *                                                                       `$allowedEmbeddedOrigins`, then to the allowed agent domains
     * @param list<string>                          $embeddedDelegations    delegations the embedded pages can hand to a host (`payment.credential`,
     *                                                                       `fulfillment.address_change`, `window.open`, ...), published as the
     *                                                                       discovery profile's embedded `config.delegate`; empty publishes none
     */
    public function __construct(
        array $enabled = [Transport::Rest],
        public readonly array $endpoints = [],
        public readonly array $allowedEmbeddedOrigins = [],
        public readonly array $versionEndpoints = [],
        public readonly array $embeddedFrameAncestors = [],
        public readonly array $embeddedDelegations = [],
    ) {
        if ($enabled === []) {
            throw new \InvalidArgumentException('TransportConfig::$enabled must enable at least one transport.');
        }

        $this->enabled = array_values(array_unique($enabled, SORT_REGULAR));

        foreach ($endpoints as $transport => $endpoint) {
            if (Transport::tryFrom((string) $transport) === null) {
                throw new \InvalidArgumentException(sprintf('TransportConfig::$endpoints names unknown transport "%s".', $transport));
            }

            ConfigAssert::nonEmpty($endpoint, sprintf('TransportConfig::$endpoints["%s"]', $transport));
        }

        if (in_array(Transport::Mcp, $this->enabled, true) && ! isset($endpoints[Transport::Mcp->value])) {
            throw new \InvalidArgumentException('The MCP transport requires an explicit "mcp" endpoint.');
        }

        ConfigAssert::listOfNonEmptyStrings($allowedEmbeddedOrigins, 'TransportConfig::$allowedEmbeddedOrigins');
        ConfigAssert::listOfNonEmptyStrings($embeddedFrameAncestors, 'TransportConfig::$embeddedFrameAncestors');
        ConfigAssert::listOfNonEmptyStrings($embeddedDelegations, 'TransportConfig::$embeddedDelegations');

        foreach ($versionEndpoints as $version => $byTransport) {
            if (UcpProtocolVersion::tryFrom((string) $version) === null) {
                throw new \InvalidArgumentException(sprintf('TransportConfig::$versionEndpoints names unknown protocol version "%s".', $version));
            }

            foreach ($byTransport as $transport => $endpoint) {
                if (Transport::tryFrom((string) $transport) === null) {
                    throw new \InvalidArgumentException(sprintf('TransportConfig::$versionEndpoints["%s"] names unknown transport "%s".', $version, $transport));
                }

                ConfigAssert::nonEmpty($endpoint, sprintf('TransportConfig::$versionEndpoints["%s"]["%s"]', $version, $transport));
            }
        }
    }

    /**
     * The explicit endpoint a version's profile advertises for a transport: the version's own entry,
     * else the shared one, else null for the SDK's default.
     */
    public function endpointFor(Transport $transport, UcpProtocolVersion $version): ?string
    {
        return $this->versionEndpoints[$version->value][$transport->value] ?? $this->endpoints[$transport->value] ?? null;
    }

    public function isEnabled(Transport $transport): bool
    {
        return in_array($transport, $this->enabled, true);
    }

    /**
     * The MCP transport needs its endpoint, so the two are validated together: pass `$endpoints` to
     * replace both at once, for example when MCP is switched on or off with its endpoint.
     *
     * @param list<Transport>            $enabled
     * @param array<string, string>|null $endpoints null keeps the current endpoints
     */
    public function withEnabled(array $enabled, ?array $endpoints = null): self
    {
        return new self(
            enabled: $enabled,
            endpoints: $endpoints ?? $this->endpoints,
            allowedEmbeddedOrigins: $this->allowedEmbeddedOrigins,
            versionEndpoints: $this->versionEndpoints,
            embeddedFrameAncestors: $this->embeddedFrameAncestors,
            embeddedDelegations: $this->embeddedDelegations,
        );
    }

    /**
     * @param array<string, string> $endpoints
     */
    public function withEndpoints(array $endpoints): self
    {
        return new self(
            enabled: $this->enabled,
            endpoints: $endpoints,
            allowedEmbeddedOrigins: $this->allowedEmbeddedOrigins,
            versionEndpoints: $this->versionEndpoints,
            embeddedFrameAncestors: $this->embeddedFrameAncestors,
            embeddedDelegations: $this->embeddedDelegations,
        );
    }

    /**
     * @param list<string> $allowedEmbeddedOrigins
     */
    public function withAllowedEmbeddedOrigins(array $allowedEmbeddedOrigins): self
    {
        return new self(
            enabled: $this->enabled,
            endpoints: $this->endpoints,
            allowedEmbeddedOrigins: $allowedEmbeddedOrigins,
            versionEndpoints: $this->versionEndpoints,
            embeddedFrameAncestors: $this->embeddedFrameAncestors,
            embeddedDelegations: $this->embeddedDelegations,
        );
    }

    /**
     * @param array<string, array<string, string>> $versionEndpoints
     */
    public function withVersionEndpoints(array $versionEndpoints): self
    {
        return new self(
            enabled: $this->enabled,
            endpoints: $this->endpoints,
            allowedEmbeddedOrigins: $this->allowedEmbeddedOrigins,
            versionEndpoints: $versionEndpoints,
            embeddedFrameAncestors: $this->embeddedFrameAncestors,
            embeddedDelegations: $this->embeddedDelegations,
        );
    }

    /**
     * @param list<string> $embeddedFrameAncestors
     */
    public function withEmbeddedFrameAncestors(array $embeddedFrameAncestors): self
    {
        return new self(
            enabled: $this->enabled,
            endpoints: $this->endpoints,
            allowedEmbeddedOrigins: $this->allowedEmbeddedOrigins,
            versionEndpoints: $this->versionEndpoints,
            embeddedFrameAncestors: $embeddedFrameAncestors,
            embeddedDelegations: $this->embeddedDelegations,
        );
    }

    /**
     * @param list<string> $embeddedDelegations
     */
    public function withEmbeddedDelegations(array $embeddedDelegations): self
    {
        return new self(
            enabled: $this->enabled,
            endpoints: $this->endpoints,
            allowedEmbeddedOrigins: $this->allowedEmbeddedOrigins,
            versionEndpoints: $this->versionEndpoints,
            embeddedFrameAncestors: $this->embeddedFrameAncestors,
            embeddedDelegations: $embeddedDelegations,
        );
    }
}
