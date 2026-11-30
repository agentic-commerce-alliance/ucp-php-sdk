<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol;

/**
 * Points at one pinned JSON Schema file, relative to a pack's schema root directory.
 */
final readonly class SchemaReference
{
    public function __construct(
        public string $path,
        public SchemaDirection $direction,
        public ?string $operation = null,
    ) {
    }
}
