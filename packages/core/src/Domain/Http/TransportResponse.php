<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Http;

use Ucp\Sdk\Enum\Transport;

/**
 * What the kernel hands back to the transport that received the request, already rendered for
 * that transport (REST JSON, a JSON-RPC envelope, embedded HTML).
 */
final class TransportResponse
{
    public function __construct(
        public readonly Transport $transport,
        public readonly HttpResponse $response,
    ) {
    }
}
