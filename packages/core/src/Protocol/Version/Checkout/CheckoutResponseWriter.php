<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol\Version\Checkout;

use Ucp\Sdk\Domain\Checkout\Actions;
use Ucp\Sdk\Domain\Checkout\Checkout;
use Ucp\Sdk\Domain\Checkout\CheckoutMessage;
use Ucp\Sdk\Domain\Checkout\LineItem;
use Ucp\Sdk\Domain\Checkout\Link;
use Ucp\Sdk\Domain\Checkout\Total;

/**
 * Encodes a `Checkout` as the response body without its `ucp` envelope.
 */
final readonly class CheckoutResponseWriter
{
    private CheckoutBuyerWriter $buyers;

    private CheckoutPaymentWriter $payments;

    public function __construct(private CheckoutWireStyle $style)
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
            'line_items' => array_map($this->lineItem(...), $checkout->lineItems),
            'totals' => array_map($this->total(...), $checkout->totals),
            'links' => array_map($this->link(...), $checkout->links),
        ];

        $optional = [
            'buyer' => $checkout->buyer === null ? null : $this->buyers->write($checkout->buyer),
            'context' => $checkout->context,
            'signals' => $checkout->signals,
            'attribution' => $checkout->attribution,
            'actions' => $this->actions($checkout->actions),
            'messages' => $checkout->messages === [] ? null : array_map($this->message(...), $checkout->messages),
            'policies' => $this->style->actions && $checkout->policies !== [] ? $checkout->policies : null,
            'expires_at' => $checkout->expiresAt,
            'continue_url' => $checkout->continueUrl,
            'payment' => $checkout->payment === null ? null : $this->payments->write($checkout->payment),
            'order' => $checkout->order,
            'ap2' => $this->ap2($checkout),
        ];

        foreach ($optional as $key => $value) {
            if ($value !== null) {
                $wire[$key] = $value;
            }
        }

        return $wire + $checkout->extensions;
    }

    /**
     * @return array<string, mixed>
     */
    private function lineItem(LineItem $item): array
    {
        $wire = [];
        if ($item->id !== null) {
            $wire['id'] = $item->id;
        }

        $wire['item'] = ['id' => $item->itemId] + array_filter([
            'title' => $item->title,
            'price' => $item->price,
            'image_url' => $item->imageUrl,
        ], static fn (mixed $value): bool => $value !== null);
        $wire['quantity'] = $item->quantity;
        $wire['totals'] = array_map($this->total(...), $item->totals);

        if ($item->parentId !== null) {
            $wire['parent_id'] = $item->parentId;
        }

        return $wire;
    }

    /**
     * @return array<string, mixed>
     */
    private function total(Total $total): array
    {
        $wire = ['type' => $total->type];
        if ($total->displayText !== null) {
            $wire['display_text'] = $total->displayText;
        }

        return $wire + ['amount' => $total->amount];
    }

    /**
     * @return array<string, string>
     */
    private function link(Link $link): array
    {
        $wire = ['type' => $link->type, 'url' => $link->url];
        if ($link->title !== null) {
            $wire['title'] = $link->title;
        }

        return $wire;
    }

    /**
     * @return array<string, mixed>
     */
    private function message(CheckoutMessage $message): array
    {
        $wire = ['type' => $message->type];
        foreach (['code' => $message->code, 'path' => $message->path, 'content_type' => $message->contentType] as $key => $value) {
            if ($value !== null) {
                $wire[$key] = $value;
            }
        }

        $wire['content'] = $message->content;
        if ($message->severity !== null) {
            $wire['severity'] = $message->severity;
        }

        return $wire + $message->extra;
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
        foreach ($actions->byType() as $type => $instances) {
            foreach ($instances as $action) {
                $entry = ['id' => $action->id];
                if ($action->config !== []) {
                    $entry['config'] = $action->config;
                }

                $wire[$type][] = $entry;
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
