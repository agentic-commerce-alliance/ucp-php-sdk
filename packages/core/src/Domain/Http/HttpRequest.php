<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Http;

/**
 * An incoming request as the SDK sees it, independent of any framework's request object.
 */
final class HttpRequest
{
    /**
     * @param array<string, string> $headers
     * @param array<string, string> $query
     */
    public function __construct(
        public readonly string $method,
        public readonly string $absoluteUri,
        public readonly array $headers = [],
        public readonly array $query = [],
        public readonly string $body = '',
    ) {
    }
}
