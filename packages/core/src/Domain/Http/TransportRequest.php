<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Http;

use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpProtocolVersion;

/**
 * An HTTP request tagged with the UCP transport that received it, entering the kernel pipeline.
 *
 * `$routeVersion` is the protocol version the route prefix binds the request to (`/ucp/v1/*` is
 * the primary version, `/ucp/2026-04-08/v1/*` the older one), or null where the route names none.
 */
final class TransportRequest
{
    public function __construct(
        public readonly Transport $transport,
        public readonly HttpRequest $request,
        public readonly ?UcpProtocolVersion $routeVersion = null,
    ) {
    }
}
