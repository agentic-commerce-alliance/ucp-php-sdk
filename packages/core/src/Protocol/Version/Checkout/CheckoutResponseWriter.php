<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol\Version\Checkout;

use Ucp\Sdk\Domain\Checkout\Checkout;
use Ucp\Sdk\Domain\Common\Actions;
use Ucp\Sdk\Domain\Common\JsonObject;
use Ucp\Sdk\Protocol\Version\Shared\AbstractCommonCodec;

/**
 * Encodes a `Checkout` as the response body without its `ucp` envelope. Line items, totals, links,
 * messages, policies, context, signals and attribution are the common types and go through the version's
 * common codec, as they do on a cart.
 */
final class CheckoutResponseWriter
{
    private readonly CheckoutBuyerWriter $buyers;

    private readonly CheckoutPaymentWriter $payments;

    public function __construct(private readonly CheckoutWireStyle $style, private readonly AbstractCommonCodec $common)
    {
        $this->buyers = new CheckoutBuyerWriter($style);
        $this->payments = new CheckoutPaymentWriter($style);
    }

    /**
     * @return array<string, mixed>
     */
    public function write(Checkout $checkout): array
    {
        $wire = [
            'id' => $checkout->id,
            'status' => $checkout->status->value,
            'currency' => $checkout->currency,
            'line_items' => array_map($this->common->encodeLineItem(...), $checkout->lineItems),
            'totals' => $this->common->encodeTotals($checkout->totals),
            'links' => array_map($this->common->encodeLink(...), $checkout->links),
        ];

        $optional = [
            'buyer' => $checkout->buyer === null ? null : $this->buyers->write($checkout->buyer),
            ...$this->contextMembers($checkout),
            'actions' => $this->actions($checkout->actions),
            'messages' => $checkout->messages === [] ? null : array_map($this->common->encodeMessage(...), $checkout->messages),
            'policies' => $this->style->actions && $checkout->policies !== [] ? array_map($this->common->encodePolicy(...), $checkout->policies) : null,
            'expires_at' => $checkout->expiresAt,
            'continue_url' => $checkout->continueUrl,
            'payment' => $checkout->payment === null ? null : $this->payments->write($checkout->payment),
            'order' => $checkout->order === null ? null : array_filter(['id' => $checkout->order->id, 'label' => $checkout->order->label, 'permalink_url' => $checkout->order->permalinkUrl], static fn (?string $value): bool => $value !== null),
            'ap2' => $this->ap2($checkout),
            'discounts' => $checkout->discounts === null ? null : $this->common->encodeDiscounts($checkout->discounts),
        ];

        foreach ($optional as $key => $value) {
            if ($value !== null) {
                $wire[$key] = $value;
            }
        }

        return $wire + $checkout->extensions;
    }

    /**
     * `context`, `signals` and `attribution`, written by the common codec so an empty one stays a JSON
     * object and `context.location` follows the version.
     *
     * @return array{context: array<string, mixed>|JsonObject|null, signals: array<string, mixed>|JsonObject|null, attribution: array<string, mixed>|JsonObject|null}
     */
    private function contextMembers(Checkout $checkout): array
    {
        return [
            'context' => $checkout->context === null ? null : $this->common->encodeContext($checkout->context),
            'signals' => $checkout->signals === null ? null : $this->common->encodeSignals($checkout->signals),
            'attribution' => $checkout->attribution === null ? null : $this->common->encodeAttribution($checkout->attribution),
        ];
    }

    /**
     * @return array<string, list<array<string, mixed>>>|null
     */
    private function actions(?Actions $actions): ?array
    {
        if (! $this->style->actions || $actions === null || $actions->isEmpty()) {
            return null;
        }

        $wire = [];
        foreach ($actions->byKey as $key => $instances) {
            foreach ($instances as $instance) {
                $entry = ['id' => $instance->id];
                if ($instance->config !== []) {
                    $entry['config'] = $instance->config;
                }

                $wire[$key][] = $entry;
            }
        }

        return $wire;
    }

    /**
     * @return array<string, string>|null
     */
    private function ap2(Checkout $checkout): ?array
    {
        $ap2 = array_filter([
            'merchant_authorization' => $checkout->ap2?->merchantAuthorization,
            'checkout_mandate' => $checkout->ap2?->checkoutMandate,
        ], static fn (?string $value): bool => $value !== null);

        return $ap2 === [] ? null : $ap2;
    }
}
