<?php

declare(strict_types=1);

namespace Ucp\Sdk\Service;

/**
 * Response of a {@see DiscoveryHttpClientInterface} call.
 */
final readonly class DiscoveryHttpResponse
{
    /** @var array<string, string> */
    public array $headers;

    /**
     * @param array<string, string> $headers header name to value (normalized to lower-case keys)
     */
    public function __construct(public int $statusCode, array $headers, public string $body)
    {
        $this->headers = array_change_key_case($headers, \CASE_LOWER);
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }
}
