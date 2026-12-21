<?php

declare(strict_types=1);

namespace Ucp\Sdk\Kernel\Operation;

use Ucp\Sdk\Enum\UcpProtocolVersion;

/**
 * A capability module whose capabilities exist only in some UCP releases.
 *
 * The registry reads this once and every surface follows it: the profile does not advertise the
 * capabilities for another version, the MCP tool list and the A2A agent card leave its operations
 * out, and a request bound to another version answers `404 endpoint_not_found` before idempotency,
 * negotiation or schema resolution run. A module that does not implement this interface is
 * available in every version.
 */
interface VersionScopedModuleInterface extends CapabilityModuleInterface
{
    /**
     * @return non-empty-list<UcpProtocolVersion>
     */
    public function availableIn(): array;
}
