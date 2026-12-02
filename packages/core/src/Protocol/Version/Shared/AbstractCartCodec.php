<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol\Version\Shared;

use Ucp\Sdk\Domain\Cart\AppliedDiscount;
use Ucp\Sdk\Domain\Cart\Cart;
use Ucp\Sdk\Domain\Cart\CartCreateCommand;
use Ucp\Sdk\Domain\Cart\CartUpdateCommand;
use Ucp\Sdk\Domain\Cart\DiscountAllocation;
use Ucp\Sdk\Domain\Cart\Discounts;
use Ucp\Sdk\Domain\Common\JsonObject;
use Ucp\Sdk\Domain\Common\LineItem;
use Ucp\Sdk\Kernel\Operation\OperationDefinition;
use Ucp\Sdk\Protocol\WireDecoderInterface;
use Ucp\Sdk\Protocol\WireEncoderInterface;

/**
 * Wire mapping of the cart operations. `create_cart`, `get_cart`, `update_cart` and
 * `cancel_cart` all answer with a cart; only the first and third take a body.
 *
 * `update_cart` is where the versions differ in the request: 2026-04-08 requires the cart `id`
 * in the body as well as in the path, 2026-08-25 omits it from the body. The decoder accepts
 * both and keeps what it finds in `CartUpdateCommand::$bodyId`; the module compares it with the
 * path. The response differences (`actions`, `policies`) come from the common codec.
 */
abstract class AbstractCartCodec implements WireEncoderInterface, WireDecoderInterface
{
    private const RESPONDS = ['create_cart', 'get_cart', 'update_cart', 'cancel_cart'];

    private const BODY = ['create_cart', 'update_cart'];

    public function __construct(
        private readonly AbstractCommonCodec $common,
    ) {
    }

    public function supports(OperationDefinition $operation): bool
    {
        return in_array($operation->name, self::RESPONDS, true);
    }

    public function decode(OperationDefinition $operation, array $payload): object
    {
        if (! in_array($operation->name, self::BODY, true)) {
            // `supports()` answers for the encoder too, so the bus also asks about the operations
            // that have no body (get and cancel). They carry nothing to decode: the module reads
            // the cart id from the call, so an empty command stands in.
            return new \stdClass();
        }

        $lineItems = [];

        foreach (WireInput::requiredList($payload, 'line_items', '') as $index => $row) {
            $lineItems[] = $this->common->decodeLineItem(WireInput::object($row, '/line_items/' . $index), '/line_items/' . $index);
        }

        $buyer = WireInput::optionalObject($payload, 'buyer', '');
        $context = WireInput::optionalObject($payload, 'context', '');
        $signals = WireInput::optionalObject($payload, 'signals', '');
        $attribution = WireInput::optionalObject($payload, 'attribution', '');
        $discounts = WireInput::optionalObject($payload, 'discounts', '');

        $common = [
            'buyer' => $buyer === null ? null : $this->common->decodeBuyer($buyer, '/buyer'),
            'context' => $context === null ? null : $this->common->decodeContext($context, '/context'),
            'signals' => $signals === null ? null : $this->common->decodeSignals($signals),
            'attribution' => $attribution === null ? null : $this->common->decodeAttribution($attribution, '/attribution'),
            // An omitted `codes` keeps the cart's codes and `[]` clears them (discount.json), so the
            // two must not decode alike.
            'discountCodes' => $discounts === null || ! array_key_exists('codes', $discounts) ? null : WireInput::stringList($discounts, 'codes', '/discounts'),
        ];

        if ($operation->name === 'create_cart') {
            return new CartCreateCommand($lineItems, ...$common);
        }

        return new CartUpdateCommand(WireInput::optionalString($payload, 'id', ''), $lineItems, ...$common);
    }

    public function encode(OperationDefinition $operation, object $result): array
    {
        if (! $result instanceof Cart) {
            throw new \LogicException(sprintf('The cart codec cannot encode %s for "%s".', $result::class, $operation->name));
        }

        return $this->encodeCart($result);
    }

    /**
     * @return array<string, mixed>
     */
    public function encodeCart(Cart $cart): array
    {
        $members = [
            'id' => $cart->id,
            'line_items' => array_map(fn (LineItem $line): array => $this->common->encodeLineItem($line), $cart->lineItems),
            'context' => $cart->context === null ? null : $this->common->encodeContext($cart->context),
            'signals' => $cart->signals === null ? null : $this->common->encodeSignals($cart->signals),
            'attribution' => $cart->attribution === null ? null : $this->common->encodeAttribution($cart->attribution),
            'buyer' => $cart->buyer === null ? null : $this->common->encodeBuyer($cart->buyer),
            'currency' => $cart->currency,
            'totals' => $this->common->encodeTotals($cart->totals),
            'discounts' => $cart->discounts === null ? null : $this->encodeDiscounts($cart->discounts),
            'messages' => $cart->messages === [] ? null : array_map($this->common->encodeMessage(...), $cart->messages),
            'links' => $cart->links === [] ? null : array_map($this->common->encodeLink(...), $cart->links),
            'continue_url' => $cart->continueUrl,
            'expires_at' => $cart->expiresAt?->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
        ];

        if ($this->common->carriesActionsAndPolicies()) {
            $members['actions'] = $cart->actions === null || $cart->actions->isEmpty() ? null : $this->common->encodeActions($cart->actions);
            $members['policies'] = $cart->policies === [] ? null : array_map($this->common->encodePolicy(...), $cart->policies);
        }

        return array_filter($members, static fn (mixed $value): bool => $value !== null);
    }

    /**
     * @return array<string, mixed>|JsonObject
     */
    private function encodeDiscounts(Discounts $discounts): array|JsonObject
    {
        $encoded = array_filter([
            'codes' => $discounts->codes === [] ? null : $discounts->codes,
            'applied' => $discounts->applied === [] ? null : array_map($this->encodeApplied(...), $discounts->applied),
        ], static fn (mixed $value): bool => $value !== null);

        return $encoded === [] ? JsonObject::empty() : $encoded;
    }

    /**
     * @return array<string, mixed>
     */
    private function encodeApplied(AppliedDiscount $discount): array
    {
        return array_filter([
            'code' => $discount->code,
            'title' => $discount->title,
            'amount' => $discount->amount,
            'automatic' => $discount->automatic ? true : null,
            'method' => $discount->method,
            'priority' => $discount->priority,
            'provisional' => $discount->provisional ? true : null,
            'eligibility' => $discount->eligibility,
            'allocations' => $discount->allocations === [] ? null : array_map(static fn (DiscountAllocation $allocation): array => ['path' => $allocation->path, 'amount' => $allocation->amount], $discount->allocations),
        ], static fn (mixed $value): bool => $value !== null);
    }
}
