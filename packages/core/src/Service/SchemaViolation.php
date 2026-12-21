<?php

declare(strict_types=1);

namespace Ucp\Sdk\Service;

/**
 * One place where a payload does not satisfy its schema. `$path` is a JSONPath-style pointer.
 */
final class SchemaViolation
{
    public function __construct(
        public readonly string $path,
        public readonly string $message,
    ) {
    }
}
