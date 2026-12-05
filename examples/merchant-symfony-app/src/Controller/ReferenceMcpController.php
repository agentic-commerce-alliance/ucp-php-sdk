<?php

declare(strict_types=1);

namespace Ucp\Example\Merchant\Controller;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Ucp\Example\Merchant\Mcp\ReferenceMcpSessionStage;
use Ucp\Sdk\Domain\Http\TransportRequest;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Kernel\UcpKernel;
use Ucp\Sdk\Symfony\Bridge\SymfonyHttpBridge;

/**
 * Reference Streamable-HTTP MCP endpoint (`POST /ucp[/<version>]/mcp`).
 *
 * Every JSON-RPC message goes through {@see UcpKernel} on {@see Transport::Mcp}, so the body is
 * size-checked and decoded once, by the kernel. A `tools/call` is a UCP operation and gets the same
 * signature verification, agent profile, negotiation, idempotency and error rendering as REST and
 * A2A. The MCP session methods, `initialize`, `tools/list` and notifications, belong to the host's
 * MCP server; {@see ReferenceMcpSessionStage} answers them here in its place.
 */
final class ReferenceMcpController
{
    public function __construct(
        private readonly UcpKernel $kernel,
        private readonly SymfonyHttpBridge $bridge,
    ) {
    }

    public function handle(Request $request, ?string $_ucp_version = null): Response
    {
        $version = $_ucp_version !== null ? UcpProtocolVersion::tryFrom($_ucp_version) : null;

        return SymfonyHttpBridge::toSymfonyResponse($this->kernel->handle(new TransportRequest(Transport::Mcp, $this->bridge->toSdkRequest($request), $version))->response);
    }
}
