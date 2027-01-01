<?php

declare(strict_types=1);

namespace Ucp\Sdk\Service;

use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Domain\Security\AgentKeyDirectory;
use Ucp\Sdk\Error\UcpProtocolException;

/**
 * Fetches the JWK set a `Signature-Agent` header points at.
 */
interface AgentKeyDirectoryFetcherInterface
{
    /**
     * @throws UcpProtocolException the same discovery errors as {@see AgentProfileFetcherInterface::fetch()}
     */
    public function fetch(string $keyDirectoryUri, RuntimeConfig $config): AgentKeyDirectory;
}
