<?php

declare(strict_types=1);

namespace Ucp\Sdk\Module;

use Ucp\Sdk\Domain\Cart\Cart;
use Ucp\Sdk\Domain\Cart\CartCreateCommand;
use Ucp\Sdk\Domain\Cart\CartReference;
use Ucp\Sdk\Domain\Cart\CartUpdateCommand;
use Ucp\Sdk\Enum\UcpCapability;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Kernel\Operation\CapabilityModuleInterface;
use Ucp\Sdk\Kernel\Operation\OperationCall;
use Ucp\Sdk\Kernel\Operation\OperationDefinition;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Provider\CartProviderInterface;
use Ucp\Sdk\Provider\DiscountProviderInterface;

/**
 * The cart capability: `create_cart`, `get_cart`, `update_cart` and `cancel_cart`.
 *
 * A provider that does not know a cart id throws `ResourceNotFoundException`; the operation bus
 * renders it as HTTP 200 with a `not_found` error envelope, as the spec requires. The discount
 * provider is optional: when the host configured one, the discount capability is enabled and the
 * request carried codes, the cart the provider returned is completed with the resolved discounts.
 * A cart that already carries discounts is returned as it is: a cart provider that applies the
 * codes itself, because they change its totals, has resolved them already.
 */
final class CartModule implements CapabilityModuleInterface
{
    public const CREATE = 'create_cart';

    public const GET = 'get_cart';

    public const UPDATE = 'update_cart';

    public const CANCEL = 'cancel_cart';

    public const OPERATIONS = [self::CREATE, self::GET, self::UPDATE, self::CANCEL];

    public function __construct(
        private readonly CartProviderInterface $provider,
        private readonly ?DiscountProviderInterface $discounts = null,
    ) {
    }

    public function capabilities(): array
    {
        return [UcpCapability::Cart->value];
    }

    public function operations(): array
    {
        $cart = UcpCapability::Cart->value;

        return [
            new OperationDefinition(
                self::CREATE,
                $cart,
                'POST',
                '/carts',
                idempotent: true,
                requestSchema: 'create_cart.request',
                responseSchema: 'create_cart.response',
                description: 'Create a cart from line items, with optional buyer, context, signals, attribution and discount codes.',
                payloadSchema: self::payloadSchema(false),
                successStatus: 201,
                toolArgument: 'cart',
            ),
            new OperationDefinition(
                self::GET,
                $cart,
                'GET',
                '/carts/{id}',
                responseSchema: 'get_cart.response',
                description: 'Fetch a cart by id.',
                hasPayload: false,
            ),
            new OperationDefinition(
                self::UPDATE,
                $cart,
                'PUT',
                '/carts/{id}',
                idempotent: true,
                requestSchema: 'update_cart.request',
                responseSchema: 'update_cart.response',
                description: 'Replace the line items and optional fields of a cart.',
                payloadSchema: self::payloadSchema(true),
                toolArgument: 'cart',
            ),
            new OperationDefinition(
                self::CANCEL,
                $cart,
                'POST',
                '/carts/{id}/cancel',
                idempotent: true,
                responseSchema: 'cancel_cart.response',
                description: 'Cancel a cart.',
                hasPayload: false,
                mcpRequiresIdempotencyKey: true,
            ),
        ];
    }

    public function execute(OperationCall $call, object|array $command, RequestContext $context): Cart
    {
        return match ($call->operation) {
            self::CREATE => $this->withDiscounts($this->provider->create($this->command($command, CartCreateCommand::class, $call), $context), $command, $context),
            self::GET => $this->provider->get($this->reference($call), $context),
            self::UPDATE => $this->update($call, $this->command($command, CartUpdateCommand::class, $call), $context),
            self::CANCEL => $this->provider->cancel($this->reference($call), $context),
            default => throw new \LogicException(sprintf('The cart module has no operation "%s".', $call->operation)),
        };
    }

    private function update(OperationCall $call, CartUpdateCommand $command, RequestContext $context): Cart
    {
        $id = $this->reference($call)->id;

        if ($command->bodyId !== null && $command->bodyId !== $id) {
            throw new UcpProtocolException(ProtocolErrorCode::InvalidRequest, 'The cart id in the request body does not match the cart id in the path.');
        }

        return $this->withDiscounts($this->provider->update($id, $command, $context), $command, $context);
    }

    /**
     * @param object|array<array-key, mixed> $command
     */
    private function withDiscounts(Cart $cart, object|array $command, RequestContext $context): Cart
    {
        if ($this->discounts === null || ! ($command instanceof CartCreateCommand || $command instanceof CartUpdateCommand) || $command->discountCodes === null) {
            return $cart;
        }

        if ($cart->discounts !== null) {
            return $cart;
        }

        $enabled = $context->config->protocol->enabledCapabilities;

        if ($enabled !== [] && ! in_array(UcpCapability::Discount->value, $enabled, true)) {
            return $cart;
        }

        return $cart->withDiscounts($this->discounts->apply($cart, $command->discountCodes, $context));
    }

    private function reference(OperationCall $call): CartReference
    {
        if ($call->resourceId === null || trim($call->resourceId) === '') {
            throw new UcpProtocolException(ProtocolErrorCode::InvalidRequest, sprintf('"%s" needs a cart id in the path.', $call->operation));
        }

        return new CartReference($call->resourceId);
    }

    /**
     * @template T of object
     *
     * @param object|array<array-key, mixed> $command
     * @param class-string<T>                $class
     *
     * @return T
     */
    private function command(object|array $command, string $class, OperationCall $call): object
    {
        return $command instanceof $class ? $command : throw new \LogicException(sprintf('Operation "%s" needs a decoded %s, got %s.', $call->operation, $class, get_debug_type($command)));
    }

    /**
     * @return array<string, mixed>
     */
    private static function payloadSchema(bool $update): array
    {
        $object = ['type' => 'object'];

        return [
            'type' => 'object',
            'required' => ['line_items'],
            'properties' => ($update ? ['id' => ['type' => 'string']] : []) + [
                'line_items' => ['type' => 'array', 'minItems' => 1, 'items' => [
                    'type' => 'object',
                    'required' => ['item', 'quantity'],
                    'properties' => [
                        'id' => ['type' => 'string'],
                        'item' => ['type' => 'object', 'required' => ['id'], 'properties' => ['id' => ['type' => 'string']]],
                        'quantity' => ['type' => 'integer', 'minimum' => 1],
                        'parent_id' => ['type' => 'string'],
                    ],
                ]],
                'buyer' => $object,
                'context' => $object,
                'signals' => $object,
                'attribution' => $object,
                'discounts' => ['type' => 'object', 'properties' => ['codes' => ['type' => 'array', 'items' => ['type' => 'string']]]],
            ],
        ];
    }
}
