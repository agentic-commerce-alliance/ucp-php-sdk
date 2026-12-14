<?php

declare(strict_types=1);

namespace Ucp\Example\Merchant\Provider;

use Ucp\Sdk\Domain\Capability\PermalinkIntent;
use Ucp\Sdk\Domain\Capability\PermalinkRedirect;
use Ucp\Sdk\Domain\Cart\CartCreateCommand;
use Ucp\Sdk\Domain\Common\Item;
use Ucp\Sdk\Domain\Common\LineItem;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Provider\PermalinkProviderInterface;

final class DemoPermalinkProvider implements PermalinkProviderInterface
{
    public function __construct(
        private readonly DemoCartProvider $carts,
    ) {
    }

    public function endpoint(RequestContext $context): string
    {
        return rtrim($context->config->protocol->baseUri, '/') . '/ucp/v1/permalink';
    }

    public function resolve(PermalinkIntent $intent, RequestContext $context): PermalinkRedirect
    {
        $base = rtrim($context->config->protocol->baseUri, '/');
        $lineItems = [];

        foreach ($intent->items as $item) {
            $lineItems[] = new LineItem(null, new Item($item->id), $item->quantity);
        }

        if ($lineItems === []) {
            return $this->fallback($context);
        }

        $discountCodes = [];

        foreach ($intent->fields as $path => $value) {
            if (str_starts_with($path, 'discounts/codes')) {
                $discountCodes[] = $value;
            }
        }

        try {
            $cart = $this->carts->create(new CartCreateCommand($lineItems, discountCodes: $discountCodes), $context);

            return new PermalinkRedirect($base . '/ucp/embedded/cart/' . rawurlencode($cart->id));
        } catch (\Throwable) {
            return $this->fallback($context);
        }
    }

    public function fallback(RequestContext $context): PermalinkRedirect
    {
        return new PermalinkRedirect(rtrim($context->config->protocol->baseUri, '/') . '/');
    }
}
