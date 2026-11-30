<?php

declare(strict_types=1);

namespace Ucp\Sdk\Service;

use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Domain\Profile\BusinessProfile;
use Ucp\Sdk\Domain\Security\AgentKeyDirectory;
use Ucp\Sdk\Protocol\ProtocolPackInterface;

/**
 * Builds the business profile served at `/.well-known/ucp` for one protocol version.
 */
interface ProfileBuilderInterface
{
    /**
     * @param AgentKeyDirectory $keys the public keys to publish; the profile controller supplies the active signing keys
     */
    public function build(RuntimeConfig $config, ProtocolPackInterface $pack, AgentKeyDirectory $keys = new AgentKeyDirectory('')): BusinessProfile;
}
