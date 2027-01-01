<?php

declare(strict_types=1);

namespace Ucp\Sdk\Kernel\Operation;

use Ucp\Sdk\Kernel\RequestContext;

/**
 * A capability module whose Business capability declaration carries a `config` object.
 *
 * The profile builder asks for it once per profile, with a context for a `GET` of that profile,
 * and publishes it on every capability the module declares. A module that does not implement this
 * interface publishes no `config`.
 */
interface ConfiguredCapabilityModuleInterface extends CapabilityModuleInterface
{
    /**
     * The `config` object for the context's protocol version, shaped as that release's
     * `business_schema` defines it.
     *
     * @return array<string, mixed>
     */
    public function capabilityConfig(RequestContext $context): array;
}
