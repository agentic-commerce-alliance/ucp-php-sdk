<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol;

/**
 * Points at one pinned JSON Schema file, relative to a pack's schema root directory.
 */
final class SchemaReference
{
    public function __construct(
        public readonly string $path,
        public readonly SchemaDirection $direction,
        public readonly ?string $operation = null,
    ) {
    }
}
