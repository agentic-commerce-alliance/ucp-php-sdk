<?php

declare(strict_types=1);

namespace Ucp\Sdk\Kernel\Operation;

/**
 * Declares one operation a capability module offers, once, for every transport.
 *
 * REST derives its route from `$httpMethod` and `$httpPath`, MCP its tool from `$toolName`,
 * `$toolArgument` and `$payloadSchema`, A2A its action from `$a2aActions`. Nothing transport-specific lives in the
 * module's `execute()`.
 */
final class OperationDefinition
{
    public const DEFAULT_TOOL_ARGUMENT = 'payload';

    public readonly string $toolName;

    public readonly string $toolArgument;

    /**
     * @param string                  $name                 unique operation name, e.g. `create_checkout`
     * @param string                  $capability           the capability id that owns the operation
     * @param string                  $httpPath             path below `/ucp/v1`, with `{id}` for the resource id
     * @param string|null             $toolName             MCP tool name; defaults to `$name`
     * @param list<string>            $a2aActions           A2A action names answering to this operation
     * @param array<string, mixed>    $payloadSchema        JSON Schema of the object payload (MCP input and docs)
     * @param bool                    $hasPayload           whether the operation takes a request body
     * @param bool                    $carriesPaymentHandlers whether the response envelope needs `payment_handlers`
     * @param int                     $successStatus        HTTP status of a successful REST response
     * @param string|null             $toolArgument         MCP argument carrying the payload, e.g. `checkout`; the UCP
     *                                                      MCP binding names it after the resource. Defaults to `payload`
     *                                                      for operations the binding does not define.
     * @param bool                    $mcpRequiresIdempotencyKey whether the UCP MCP binding requires
     *                                                      `meta["idempotency-key"]` on this tool. REST requires the
     *                                                      `Idempotency-Key` header on every idempotent operation, the MCP
     *                                                      binding only on some (`complete_checkout`, `cancel_checkout` and
     *                                                      `cancel_cart` in the pinned `mcp.openrpc.json`).
     * @param bool                    $idempotencyKeyOptional whether the specification only recommends the key, as
     *                                                      for `ask_business`. Such an operation replays a repeated key but
     *                                                      runs without one even when the configuration requires keys.
     */
    public function __construct(
        public readonly string $name,
        public readonly string $capability,
        public readonly string $httpMethod,
        public readonly string $httpPath,
        public readonly bool $idempotent = false,
        public readonly ?string $requestSchema = null,
        public readonly ?string $responseSchema = null,
        ?string $toolName = null,
        public readonly array $a2aActions = [],
        public readonly string $description = '',
        public readonly array $payloadSchema = [],
        public readonly bool $hasPayload = true,
        public readonly bool $carriesPaymentHandlers = false,
        public readonly int $successStatus = 200,
        ?string $toolArgument = null,
        public readonly bool $mcpRequiresIdempotencyKey = false,
        public readonly bool $idempotencyKeyOptional = false,
    ) {
        if (trim($name) === '' || trim($capability) === '') {
            throw new \InvalidArgumentException('An operation needs a name and a capability.');
        }

        if (! str_starts_with($httpPath, '/')) {
            throw new \InvalidArgumentException(sprintf('Operation "%s" path must start with "/".', $name));
        }

        if ($mcpRequiresIdempotencyKey && $idempotencyKeyOptional) {
            throw new \InvalidArgumentException(sprintf('Operation "%s" cannot both require an idempotency key and leave it optional.', $name));
        }

        if ($mcpRequiresIdempotencyKey && ! $idempotent) {
            throw new \InvalidArgumentException(sprintf('Operation "%s" can only require an idempotency key when it is idempotent.', $name));
        }

        if ($successStatus < 200 || $successStatus > 299) {
            throw new \InvalidArgumentException(sprintf('Operation "%s" success status must be 2xx.', $name));
        }

        $this->toolName = $toolName ?? $name;
        $this->toolArgument = $toolArgument ?? self::DEFAULT_TOOL_ARGUMENT;

        if (in_array($this->toolArgument, ['', 'meta', 'id'], true)) {
            throw new \InvalidArgumentException(sprintf('Operation "%s" tool argument must not be empty, "meta" or "id".', $name));
        }
    }

    public function takesId(): bool
    {
        return str_contains($this->httpPath, '{id}');
    }
}
