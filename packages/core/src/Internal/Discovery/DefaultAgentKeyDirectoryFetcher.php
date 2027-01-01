<?php

declare(strict_types=1);

namespace Ucp\Sdk\Internal\Discovery;

use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Domain\Security\AgentKeyDirectory;
use Ucp\Sdk\Service\AgentKeyDirectoryFetcherInterface;

/**
 * Fetches an agent's signing-key directory under the discovery rules, restricted to the hosts
 * the runtime allows agents to publish keys from.
 *
 * @internal
 */
final class DefaultAgentKeyDirectoryFetcher implements AgentKeyDirectoryFetcherInterface
{
    public function __construct(private readonly DiscoveryDocumentFetcher $documents)
    {
    }

    public function fetch(string $keyDirectoryUri, RuntimeConfig $config): AgentKeyDirectory
    {
        return AgentKeyDirectory::fromArray($keyDirectoryUri, $this->documents->fetch($keyDirectoryUri, $config, $config->security->allowedAgentDomains));
    }
}
