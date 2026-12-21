<?php

declare(strict_types=1);

namespace Ucp\Sdk\Module;

use Ucp\Sdk\Domain\Checkout\Checkout;
use Ucp\Sdk\Domain\Checkout\CheckoutCompleteCommand;
use Ucp\Sdk\Domain\Checkout\CheckoutCreateCommand;
use Ucp\Sdk\Domain\Checkout\CheckoutUpdateCommand;
use Ucp\Sdk\Enum\UcpCapability;
use Ucp\Sdk\Kernel\Operation\CapabilityModuleInterface;
use Ucp\Sdk\Kernel\Operation\OperationCall;
use Ucp\Sdk\Kernel\Operation\OperationDefinition;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Protocol\Version\Shared\WireInput;
use Ucp\Sdk\Provider\CheckoutProviderInterface;
use Ucp\Sdk\Provider\Extension\CheckoutExtensionInterface;
use Ucp\Sdk\Provider\Extension\StoredCheckout;

/**
 * `dev.ucp.shopping.checkout`: create, read, update, complete and cancel a checkout session.
 *
 * The module only routes. Pricing, stock, payment and order creation belong to the host's
 * `CheckoutProviderInterface`; protocol rules that sit around it (AP2, split payments) are
 * `CheckoutExtensionInterface` guards that run before the provider sees a write.
 */
final class CheckoutModule implements CapabilityModuleInterface
{
    public const CREATE = 'create_checkout';

    public const GET = 'get_checkout';

    public const UPDATE = 'update_checkout';

    public const COMPLETE = 'complete_checkout';

    public const CANCEL = 'cancel_checkout';

    public const OPERATIONS = [self::CREATE, self::GET, self::UPDATE, self::COMPLETE, self::CANCEL];

    /**
     * @param iterable<CheckoutExtensionInterface> $extensions
     */
    public function __construct(
        private readonly CheckoutProviderInterface $provider,
        private readonly iterable $extensions = [],
    ) {
    }

    public function capabilities(): array
    {
        return [UcpCapability::Checkout->value];
    }

    public function operations(): array
    {
        $capability = UcpCapability::Checkout->value;
        $payload = ['type' => 'object', 'additionalProperties' => true];

        return [
            new OperationDefinition(self::CREATE, $capability, 'POST', '/checkout-sessions', true, 'create_checkout.request', 'create_checkout.response', null, ['create_checkout'], 'Create a checkout session.', $payload, true, true, 201, toolArgument: 'checkout'),
            new OperationDefinition(self::GET, $capability, 'GET', '/checkout-sessions/{id}', false, null, 'get_checkout.response', null, ['get_checkout'], 'Read a checkout session.', [], false, true),
            new OperationDefinition(self::UPDATE, $capability, 'PUT', '/checkout-sessions/{id}', true, 'update_checkout.request', 'update_checkout.response', null, ['update_checkout'], 'Replace the mutable parts of a checkout session.', $payload, true, true, toolArgument: 'checkout'),
            new OperationDefinition(self::COMPLETE, $capability, 'POST', '/checkout-sessions/{id}/complete', true, 'complete_checkout.request', 'complete_checkout.response', null, ['complete_checkout'], 'Pay for and complete a checkout session.', $payload, true, true, toolArgument: 'checkout', mcpRequiresIdempotencyKey: true),
            new OperationDefinition(self::CANCEL, $capability, 'POST', '/checkout-sessions/{id}/cancel', true, null, 'cancel_checkout.response', null, ['cancel_checkout'], 'Cancel a checkout session.', [], false, true, mcpRequiresIdempotencyKey: true),
        ];
    }

    public function execute(OperationCall $call, object|array $command, RequestContext $context): Checkout
    {
        return match ($call->operation) {
            self::CREATE => $this->create($command, $context),
            self::GET => $this->provider->get($this->id($call), $context),
            self::UPDATE => $this->update($call, $command, $context),
            self::COMPLETE => $this->complete($call, $command, $context),
            self::CANCEL => $this->provider->cancel($this->id($call), $context),
            default => throw new \LogicException(sprintf('Operation "%s" does not belong to the checkout module.', $call->operation)),
        };
    }

    /**
     * @param object|array<array-key, mixed> $command
     */
    private function create(object|array $command, RequestContext $context): Checkout
    {
        $command = $this->command($command, CheckoutCreateCommand::class);
        $this->guard($command, null, $context);

        return $this->provider->create($command, $context);
    }

    /**
     * @param object|array<array-key, mixed> $command
     */
    private function update(OperationCall $call, object|array $command, RequestContext $context): Checkout
    {
        $command = $this->command($command, CheckoutUpdateCommand::class)->withId($this->id($call));
        $this->guard($command, null, $context);

        return $this->provider->update($command, $context);
    }

    /**
     * @param object|array<array-key, mixed> $command
     */
    private function complete(OperationCall $call, object|array $command, RequestContext $context): Checkout
    {
        $command = $this->command($command, CheckoutCompleteCommand::class)->withId($this->id($call));
        $id = $command->id;
        $stored = new StoredCheckout(fn (): array => $this->wire($this->provider->get($id, $context), $context));
        $this->guard($command, $stored, $context);

        return $this->provider->complete($command, $context);
    }

    private function guard(object $command, ?StoredCheckout $stored, RequestContext $context): void
    {
        foreach ($this->extensions as $extension) {
            $extension->guard($command, $stored, $context);
        }
    }

    /**
     * The stored session as it would go on the wire, so guards compare what the platform saw.
     *
     * @return array<array-key, mixed>
     */
    private function wire(Checkout $checkout, RequestContext $context): array
    {
        foreach ($this->operations() as $definition) {
            if ($definition->name === self::GET) {
                return $context->requirePack()->wireEncoder()->encode($definition, $checkout);
            }
        }

        throw new \LogicException('The checkout module declares no get_checkout operation.');
    }

    private function id(OperationCall $call): string
    {
        if ($call->resourceId === null || $call->resourceId === '') {
            throw WireInput::fail('/id', 'The checkout session id is missing from the request path.');
        }

        return $call->resourceId;
    }

    /**
     * @template T of object
     *
     * @param object|array<array-key, mixed> $command
     * @param class-string<T>                $class
     *
     * @return T
     */
    private function command(object|array $command, string $class): object
    {
        if (! $command instanceof $class) {
            throw new \LogicException(sprintf('Expected a %s; is the protocol pack missing a checkout wire decoder?', $class));
        }

        return $command;
    }
}
