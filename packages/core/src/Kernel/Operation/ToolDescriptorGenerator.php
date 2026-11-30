<?php

declare(strict_types=1);

namespace Ucp\Sdk\Kernel\Operation;

/**
 * Derives tool descriptors from the operation registry, so MCP tools never drift from the REST
 * operations they front.
 *
 * Writes take an object `payload` (plus `id` where the operation addresses a resource); they are
 * never modelled as JSON-encoded string arguments.
 */
final class ToolDescriptorGenerator
{
    /**
     * @param list<string>|null $capabilities only operations of these capability ids; null for all
     *
     * @return list<ToolDescriptor>
     */
    public function generate(OperationRegistry $registry, ?array $capabilities = null): array
    {
        $tools = [];

        foreach ($registry->definitions() as $definition) {
            if ($capabilities !== null && ! in_array($definition->capability, $capabilities, true)) {
                continue;
            }

            $tools[] = new ToolDescriptor($definition->toolName, $definition->description, $this->inputSchema($definition), $definition);
        }

        return $tools;
    }

    /**
     * @return array<string, mixed>
     */
    private function inputSchema(OperationDefinition $definition): array
    {
        $properties = [];
        $required = [];

        if ($definition->takesId()) {
            $properties['id'] = ['type' => 'string', 'minLength' => 1];
            $required[] = 'id';
        }

        if ($definition->hasPayload) {
            $properties['payload'] = $definition->payloadSchema !== [] ? $definition->payloadSchema : ['type' => 'object'];
            $required[] = 'payload';
        }

        return [
            'type' => 'object',
            'properties' => $properties === [] ? new \stdClass() : $properties,
            'required' => $required,
            'additionalProperties' => false,
        ];
    }
}
