<?php

declare(strict_types=1);

namespace Ucp\Sdk\Kernel\Operation;

/**
 * An MCP-style tool derived from an operation definition.
 */
final class ToolDescriptor
{
    /**
     * @param array<string, mixed> $inputSchema
     */
    public function __construct(
        public readonly string $name,
        public readonly string $description,
        public readonly array $inputSchema,
        public readonly OperationDefinition $operation,
    ) {
    }
}
