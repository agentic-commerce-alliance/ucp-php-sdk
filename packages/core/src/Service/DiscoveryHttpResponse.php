<?php

declare(strict_types=1);

namespace Ucp\Sdk\Service;

/**
 * Response of a {@see DiscoveryHttpClientInterface} call.
 */
final class DiscoveryHttpResponse
{
    /** @var array<string, string> */
    public readonly array $headers;

    /**
     * @param array<string, string> $headers header name to value (normalized to lower-case keys)
     */
    public function __construct(public readonly int $statusCode, array $headers, public readonly string $body)
    {
        $this->headers = array_change_key_case($headers, \CASE_LOWER);
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }
}
