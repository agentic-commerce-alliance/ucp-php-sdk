<?php

declare(strict_types=1);

namespace Ucp\Sdk\Service;

use Ucp\Sdk\Error\UcpProtocolException;

/**
 * The one outbound HTTP seam of discovery: a bounded GET of a profile or key directory.
 *
 * Implementations must not follow redirects (the spec forbids it), must connect to the address
 * in `$resolve` when the host is listed there (so the address that passed the safety check is
 * the one dialled), and must stop reading at `$maxBytes`.
 */
interface DiscoveryHttpClientInterface
{
    /**
     * @param array<string, string> $headers request headers
     * @param array<string, string> $resolve host to the IP address it was validated against
     *
     * @throws UcpProtocolException `profile_unreachable` when the peer cannot be reached,
     *                              `profile_malformed` when the body exceeds `$maxBytes`
     */
    public function get(string $uri, array $headers, int $timeoutSeconds, int $maxBytes, array $resolve = []): DiscoveryHttpResponse;
}
