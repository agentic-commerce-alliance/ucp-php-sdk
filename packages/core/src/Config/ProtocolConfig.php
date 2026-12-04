<?php

declare(strict_types=1);

namespace Ucp\Sdk\Config;

use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Internal\Config\ConfigAssert;

/**
 * Which protocol versions and capabilities this business serves, and where.
 */
final class ProtocolConfig
{
    /**
     * @var list<UcpProtocolVersion>
     */
    public readonly array $enabledVersions;

    /**
     * @param list<UcpProtocolVersion>|null $enabledVersions         the versions mounted side by side; null serves only the primary one
     * @param list<string>                  $enabledCapabilities     capability ids to publish; empty publishes whatever is registered
     * @param array<string, string>         $externalSupportedVersions older versions served by another deployment, keyed by `YYYY-MM-DD`, valued with that deployment's profile URI; advertised only
     * @param bool                          $fulfillmentOnCatalog    whether `dev.ucp.shopping.fulfillment` also extends `catalog.search` and `catalog.lookup` (2026-08-25 and later).
     *                                                               Turn it on only when the catalog provider fills `fulfillment` on every variant; off, the
     *                                                               profile scopes fulfillment to checkout, as the spec lets a business do
     */
    public function __construct(
        public readonly string $baseUri,
        public readonly UcpProtocolVersion $primaryVersion = UcpProtocolVersion::V20260825,
        ?array $enabledVersions = null,
        public readonly array $enabledCapabilities = [],
        public readonly array $externalSupportedVersions = [],
        public readonly bool $fulfillmentOnCatalog = false,
    ) {
        ConfigAssert::baseUri($baseUri, 'ProtocolConfig::$baseUri');

        $enabledVersions ??= [$primaryVersion];

        if (! in_array($primaryVersion, $enabledVersions, true)) {
            throw new \InvalidArgumentException(sprintf('ProtocolConfig::$enabledVersions must contain the primary version %s.', $primaryVersion->value));
        }

        foreach ($enabledVersions as $version) {
            if (! in_array($version, UcpProtocolVersion::servableVersions(), true)) {
                throw new \InvalidArgumentException(sprintf('Protocol version %s is not servable by this release.', $version->value));
            }
        }

        $this->enabledVersions = array_values(array_unique($enabledVersions, SORT_REGULAR));

        ConfigAssert::listOfNonEmptyStrings($enabledCapabilities, 'ProtocolConfig::$enabledCapabilities');

        // The keys are wire values, so they are checked as strings: an integer-like key would
        // have been cast by PHP before it ever reached this constructor.
        foreach ($externalSupportedVersions as $version => $profileUri) {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $version) !== 1) {
                throw new \InvalidArgumentException(sprintf('ProtocolConfig::$externalSupportedVersions keys must be UCP version dates (YYYY-MM-DD), "%s" given.', $version));
            }

            ConfigAssert::nonEmpty($profileUri, sprintf('ProtocolConfig::$externalSupportedVersions["%s"]', $version));
        }
    }

    public function serves(UcpProtocolVersion $version): bool
    {
        return in_array($version, $this->enabledVersions, true);
    }
}
