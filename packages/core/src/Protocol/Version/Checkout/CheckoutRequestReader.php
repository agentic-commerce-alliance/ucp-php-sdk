<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol\Version\Checkout;

use Ucp\Sdk\Domain\Checkout\Ap2Data;
use Ucp\Sdk\Domain\Checkout\CheckoutCompleteCommand;
use Ucp\Sdk\Domain\Checkout\CheckoutCreateCommand;
use Ucp\Sdk\Domain\Checkout\CheckoutUpdateCommand;
use Ucp\Sdk\Domain\Checkout\Payment;
use Ucp\Sdk\Domain\Common\Attribution;
use Ucp\Sdk\Domain\Common\Buyer;
use Ucp\Sdk\Domain\Common\Context;
use Ucp\Sdk\Domain\Common\Item;
use Ucp\Sdk\Domain\Common\LineItem;
use Ucp\Sdk\Domain\Common\Signals;
use Ucp\Sdk\Protocol\Version\Shared\AbstractCommonCodec;
use Ucp\Sdk\Protocol\Version\Shared\WireInput;

/**
 * Decodes the three checkout request bodies into commands. `context`, `signals` and `attribution`
 * go through the version's common codec, as they do on a cart. `discounts.codes` becomes the
 * commands' `discountCodes`; members this reader does not model (`fulfillment`, ...) go to
 * `extensions` untouched.
 */
final class CheckoutRequestReader
{
    private const COMMON = ['id', 'ucp', 'line_items', 'buyer', 'context', 'signals', 'attribution', 'payment', 'discounts'];

    private readonly CheckoutBuyerReader $buyers;

    private readonly CheckoutPaymentReader $payments;

    public function __construct(CheckoutWireStyle $style, private readonly AbstractCommonCodec $common)
    {
        $this->buyers = new CheckoutBuyerReader($style);
        $this->payments = new CheckoutPaymentReader($style);
    }

    /**
     * @param array<array-key, mixed> $payload
     */
    public function create(array $payload): CheckoutCreateCommand
    {
        $body = WireInput::object($payload, '');
        $cartId = WireInput::optionalString($body, 'cart_id', '');
        [$buyer, $context, $signals, $attribution, $payment, $extensions] = $this->envelopeFields($body);

        return new CheckoutCreateCommand(
            $this->lineItems($body, $cartId === null),
            $cartId,
            $buyer,
            $context,
            $signals,
            $attribution,
            $payment,
            $extensions,
            $this->discountCodes($body),
        );
    }

    /**
     * The id comes from the path; the body's own `id` (2026-04-08 allows one) is kept as a fallback.
     *
     * @param array<array-key, mixed> $payload
     */
    public function update(array $payload): CheckoutUpdateCommand
    {
        $body = WireInput::object($payload, '');
        [$buyer, $context, $signals, $attribution, $payment, $extensions] = $this->envelopeFields($body);

        return new CheckoutUpdateCommand(
            WireInput::optionalString($body, 'id', '') ?? '',
            $this->lineItems($body, true),
            $buyer,
            $context,
            $signals,
            $attribution,
            $payment,
            $extensions,
            $this->discountCodes($body),
        );
    }

    /**
     * An omitted `codes` keeps the session's codes and `[]` clears them (`shopping/discount.json`,
     * `$defs/discounts_object`), so the two must not decode alike.
     *
     * @param array<string, mixed> $body
     *
     * @return list<string>|null
     */
    private function discountCodes(array $body): ?array
    {
        $discounts = WireInput::optionalObject($body, 'discounts', '');

        return $discounts === null || ! array_key_exists('codes', $discounts) ? null : WireInput::stringList($discounts, 'codes', '/discounts');
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array{?Buyer, ?Context, ?Signals, ?Attribution, ?Payment, array<string, mixed>}
     */
    private function envelopeFields(array $body): array
    {
        return [
            $this->buyers->read($body, ''),
            $this->context($body),
            $this->signals($body),
            $this->attribution($body),
            $this->payments->read($body, false),
            $this->extensions($body, ['cart_id', 'ap2']),
        ];
    }

    /**
     * `cart_id` is ignored here: businesses MUST ignore it on complete. So is `discounts`, which
     * `shopping/discount.json` marks `"complete": "omit"`.
     *
     * @param array<array-key, mixed> $payload
     */
    public function complete(array $payload): CheckoutCompleteCommand
    {
        $body = WireInput::object($payload, '');
        $payment = $this->payments->read($body, true);
        \assert($payment !== null);

        return new CheckoutCompleteCommand(
            WireInput::optionalString($body, 'id', '') ?? '',
            $payment,
            $this->ap2($body),
            null,
            $this->signals($body),
            $this->attribution($body),
            $this->extensions($body, ['cart_id', 'ap2']),
        );
    }

    /**
     * @param array<string, mixed> $body
     */
    private function context(array $body): ?Context
    {
        $context = WireInput::optionalObject($body, 'context', '');

        return $context === null ? null : $this->common->decodeContext($context, '/context');
    }

    /**
     * @param array<string, mixed> $body
     */
    private function signals(array $body): ?Signals
    {
        $signals = WireInput::optionalObject($body, 'signals', '');

        return $signals === null ? null : $this->common->decodeSignals($signals);
    }

    /**
     * @param array<string, mixed> $body
     */
    private function attribution(array $body): ?Attribution
    {
        $attribution = WireInput::optionalObject($body, 'attribution', '');

        return $attribution === null ? null : $this->common->decodeAttribution($attribution, '/attribution');
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return list<LineItem>
     */
    private function lineItems(array $body, bool $required): array
    {
        $items = [];
        foreach (WireInput::list($body['line_items'] ?? [], '/line_items') as $index => $raw) {
            $items[] = $this->lineItem(WireInput::object($raw, '/line_items/' . $index), '/line_items/' . $index);
        }

        if ($required && $items === []) {
            throw WireInput::fail('/line_items', '"line_items" must hold at least one item.');
        }

        return $items;
    }

    /**
     * @param array<string, mixed> $raw
     */
    private function lineItem(array $raw, string $path): LineItem
    {
        $item = WireInput::object($raw['item'] ?? null, $path . '/item');
        $quantity = WireInput::requiredInt($raw, 'quantity', $path);
        if ($quantity < 1) {
            throw WireInput::fail($path . '/quantity', '"quantity" must be at least 1.');
        }

        return new LineItem(
            WireInput::optionalString($raw, 'id', $path),
            new Item(WireInput::nonEmptyString($item, 'id', $path . '/item')),
            $quantity,
            parentId: WireInput::optionalString($raw, 'parent_id', $path),
        );
    }

    /**
     * @param array<string, mixed> $body
     */
    private function ap2(array $body): ?Ap2Data
    {
        $ap2 = WireInput::optionalObject($body, 'ap2', '');
        if ($ap2 === null) {
            return null;
        }

        return new Ap2Data(
            WireInput::optionalString($ap2, 'merchant_authorization', '/ap2'),
            WireInput::optionalString($ap2, 'checkout_mandate', '/ap2'),
        );
    }

    /**
     * @param array<string, mixed> $body
     * @param list<string>         $also
     *
     * @return array<string, mixed>
     */
    private function extensions(array $body, array $also): array
    {
        return array_diff_key($body, array_flip([...self::COMMON, ...$also]));
    }
}
