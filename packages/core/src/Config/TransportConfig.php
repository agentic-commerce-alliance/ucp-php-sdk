<?php

declare(strict_types=1);

namespace Ucp\Sdk\Config;

use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Internal\Config\ConfigAssert;

/**
 * Which transports answer. REST is the baseline; the others are opt-in.
 */
final readonly class TransportConfig
{
    /**
     * @var list<Transport>
     */
    public array $enabled;

    /**
     * @param list<Transport>       $enabled
     * @param array<string, string> $endpoints             explicit endpoint per transport value, for transports this SDK does not host itself (MCP)
     * @param list<string>          $allowedEmbeddedOrigins origins allowed to frame the embedded pages
     */
    public function __construct(
        array $enabled = [Transport::Rest],
        public array $endpoints = [],
        public array $allowedEmbeddedOrigins = [],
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
    }

    public function isEnabled(Transport $transport): bool
    {
        return in_array($transport, $this->enabled, true);
    }
}
