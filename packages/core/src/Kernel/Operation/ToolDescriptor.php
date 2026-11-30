<?php

declare(strict_types=1);

namespace Ucp\Sdk\Kernel\Operation;

/**
 * An MCP-style tool derived from an operation definition.
 */
final readonly class ToolDescriptor
{
    /**
     * @param array<string, mixed> $inputSchema
     */
    public function __construct(
        public string $name,
        public string $description,
        public array $inputSchema,
        public OperationDefinition $operation,
    ) {
    }
}
