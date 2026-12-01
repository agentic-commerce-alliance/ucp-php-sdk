<?php

declare(strict_types=1);

namespace Ucp\Sdk\Kernel\Operation;

use Ucp\Sdk\Enum\UcpProtocolVersion;

/**
 * Derives tool descriptors from the operation registry, so MCP tools never drift from the REST
 * operations they front.
 *
 * Arguments follow the UCP MCP binding (the pinned `mcp.openrpc.json` files): every tool takes `meta`
 * (the platform profile and, for retries, the idempotency key), `id` where the operation
 * addresses a resource, and the request body as an object under the operation's
 * {@see OperationDefinition::$toolArgument}, e.g. `checkout`. The body is never modelled as a
 * JSON-encoded string.
 */
final class ToolDescriptorGenerator
{
    /**
     * The binding's `#/components/schemas/meta`; both keys map to the HTTP headers of the same name.
     */
    private const META_SCHEMA = [
        'type' => 'object',
        'description' => 'Request metadata.',
        'required' => ['ucp-agent'],
        'additionalProperties' => true,
        'properties' => [
            'ucp-agent' => [
                'type' => 'object',
                'description' => 'Platform agent identification. Maps to HTTP UCP-Agent header.',
                'required' => ['profile'],
                'properties' => [
                    'profile' => ['type' => 'string', 'format' => 'uri', 'description' => "URL to the platform's UCP profile document."],
                ],
            ],
            'idempotency-key' => [
                'type' => 'string',
                'format' => 'uuid',
                'description' => 'Unique key for retry safety. Maps to HTTP Idempotency-Key header.',
            ],
        ],
    ];

    /**
     * Tools whose `meta` also requires `idempotency-key`: in both pinned bindings these methods
     * declare `allOf: [meta, {required: [ucp-agent, idempotency-key]}]`. The binding, not the REST
     * contract, decides this; REST requires the header on every write.
     */
    private const KEY_REQUIRED_TOOLS = ['complete_checkout', 'cancel_checkout', 'cancel_cart'];

    /**
     * @param list<string>|null $capabilities only operations of these capability ids; null for all
     * @param UcpProtocolVersion|null $version only operations served in this version; null for all
     *
     * @return list<ToolDescriptor>
     */
    public function generate(OperationRegistry $registry, ?array $capabilities = null, ?UcpProtocolVersion $version = null): array
    {
        $tools = [];

        foreach ($registry->definitions() as $definition) {
            if ($capabilities !== null && ! in_array($definition->capability, $capabilities, true)) {
                continue;
            }

            if ($version !== null && ! $registry->isServed($definition, $version)) {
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
        $meta = self::META_SCHEMA;

        if (in_array($definition->toolName, self::KEY_REQUIRED_TOOLS, true)) {
            $meta['required'] = ['ucp-agent', 'idempotency-key'];
        }

        $properties = ['meta' => $meta];
        $required = ['meta'];

        if ($definition->takesId()) {
            $properties['id'] = ['type' => 'string', 'minLength' => 1];
            $required[] = 'id';
        }

        if ($definition->hasPayload) {
            $properties[$definition->toolArgument] = $definition->payloadSchema !== [] ? $definition->payloadSchema : ['type' => 'object'];
            $required[] = $definition->toolArgument;
        }

        return [
            'type' => 'object',
            'properties' => $properties,
            'required' => $required,
            'additionalProperties' => false,
        ];
    }
}
