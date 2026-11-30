<?php

declare(strict_types=1);

namespace Ucp\Sdk\Service;

/**
 * Response of a {@see DiscoveryHttpClientInterface} call.
 */
final readonly class DiscoveryHttpResponse
{
    /**
     * @param array<string, string> $headers lower-cased header name to value
     */
    public function __construct(public int $statusCode, public array $headers, public string $body)
    {
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }
}
