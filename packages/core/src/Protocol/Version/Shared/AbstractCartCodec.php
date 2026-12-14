<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol\Version\Shared;

use Ucp\Sdk\Domain\Cart\Cart;
use Ucp\Sdk\Domain\Cart\CartCreateCommand;
use Ucp\Sdk\Domain\Cart\CartUpdateCommand;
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

        $lineItems = $this->decodeLineItems($payload);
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

    /**
     * The cart schema accepts an empty `line_items`, the cart commands do not. Refused here, the
     * caller learns why; thrown by the command, it would be an internal error.
     *
     * @param array<array-key, mixed> $payload
     *
     * @return non-empty-list<LineItem>
     */
    private function decodeLineItems(array $payload): array
    {
        $lineItems = [];

        foreach (WireInput::requiredList($payload, 'line_items', '') as $index => $row) {
            $lineItems[] = $this->common->decodeLineItem(WireInput::object($row, '/line_items/' . $index), '/line_items/' . $index);
        }

        return $lineItems !== [] ? $lineItems : throw WireInput::fail('/line_items', '"/line_items" must hold at least one item.');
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
            'discounts' => $cart->discounts === null ? null : $this->common->encodeDiscounts($cart->discounts),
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
}
