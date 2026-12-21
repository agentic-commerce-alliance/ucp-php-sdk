<?php

declare(strict_types=1);

namespace Ucp\Example\Merchant\Provider;

use Ucp\Example\Merchant\Catalog\DemoCatalogFixture;
use Ucp\Example\Merchant\State\MerchantStateStore;
use Ucp\Sdk\Domain\Cart\Cart;
use Ucp\Sdk\Domain\Cart\CartCreateCommand;
use Ucp\Sdk\Domain\Cart\CartReference;
use Ucp\Sdk\Domain\Cart\CartUpdateCommand;
use Ucp\Sdk\Domain\Cart\Discounts;
use Ucp\Sdk\Domain\Common\Attribution;
use Ucp\Sdk\Domain\Common\Buyer;
use Ucp\Sdk\Domain\Common\Context;
use Ucp\Sdk\Domain\Common\EmbeddedSession;
use Ucp\Sdk\Domain\Common\Item;
use Ucp\Sdk\Domain\Common\LineItem;
use Ucp\Sdk\Domain\Common\Link;
use Ucp\Sdk\Domain\Common\Message;
use Ucp\Sdk\Domain\Common\MessageType;
use Ucp\Sdk\Domain\Common\Signals;
use Ucp\Sdk\Domain\Common\Total;
use Ucp\Sdk\Error\BusinessOutcomeException;
use Ucp\Sdk\Error\ResourceNotFoundException;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Provider\CartProviderInterface;

final class DemoCartProvider implements CartProviderInterface
{
    public function __construct(
        private readonly MerchantStateStore $store,
        private readonly DemoCatalogFixture $catalog,
        private readonly DemoDiscountProvider $discounts,
    ) {
    }

    public function create(CartCreateCommand $command, RequestContext $context): Cart
    {
        $baseUri = $context->config->protocol->baseUri;
        $id = $this->store->nextId('cart');
        $record = $this->buildRecord($id, $command->lineItems, $command->discountCodes ?? [], $command->buyer, $command->context, $command->signals, $command->attribution, $baseUri);

        $this->store->transaction(static function (array &$state) use ($id, $record): void {
            $state['carts'][$id] = $record;
        });

        return $this->hydrate($record, $baseUri);
    }

    public function get(CartReference $reference, RequestContext $context): Cart
    {
        $record = $this->store->read(static fn (array $state): ?array => $state['carts'][$reference->id] ?? null);

        if ($record === null) {
            throw ResourceNotFoundException::forResource('cart', $reference->id);
        }

        return $this->hydrate($record, $context->config->protocol->baseUri);
    }

    public function update(string $id, CartUpdateCommand $command, RequestContext $context): Cart
    {
        $baseUri = $context->config->protocol->baseUri;

        $record = $this->store->transaction(function (array &$state) use ($id, $command, $baseUri): array {
            if (! isset($state['carts'][$id])) {
                throw ResourceNotFoundException::forResource('cart', $id);
            }

            // A request without `discounts.codes` keeps the codes the cart already holds.
            $codes = $command->discountCodes ?? (is_array($state['carts'][$id]['discount_codes'] ?? null) ? array_values(array_filter($state['carts'][$id]['discount_codes'], 'is_string')) : []);
            $updated = $this->buildRecord($id, $command->lineItems, $codes, $command->buyer, $command->context, $command->signals, $command->attribution, $baseUri);
            $state['carts'][$id] = $updated;

            return $updated;
        });

        return $this->hydrate($record, $baseUri);
    }

    public function cancel(CartReference $reference, RequestContext $context): Cart
    {
        $baseUri = $context->config->protocol->baseUri;

        $record = $this->store->transaction(static function (array &$state) use ($reference): array {
            if (! isset($state['carts'][$reference->id])) {
                throw ResourceNotFoundException::forResource('cart', $reference->id);
            }

            $existing = $state['carts'][$reference->id];
            unset($state['carts'][$reference->id]);

            return $existing;
        });

        return $this->hydrate($record, $baseUri);
    }

    /**
     * @param list<LineItem> $inputs
     * @param list<string>   $discountCodes
     *
     * @return array<string, mixed>
     */
    private function buildRecord(
        string $id,
        array $inputs,
        array $discountCodes,
        ?Buyer $buyer,
        ?Context $context,
        ?Signals $signals,
        ?Attribution $attribution,
        string $baseUri,
    ): array {
        $lines = [];
        $subtotal = 0;

        foreach ($inputs as $index => $line) {
            $found = $this->catalog->findVariant($baseUri, $line->item->id);

            if ($found === null) {
                throw ResourceNotFoundException::forResource('item', $line->item->id);
            }

            $variant = $found['variant'];

            if ($variant->availability?->available === false) {
                throw new BusinessOutcomeException('out_of_stock', sprintf('Item "%s" is currently out of stock.', $variant->id));
            }

            $unitPrice = $variant->price->amount;
            $lineSubtotal = $unitPrice * $line->quantity;
            $subtotal += $lineSubtotal;

            $lines[] = [
                'id' => $line->id ?? sprintf('line_%d', $index + 1),
                'item_id' => $variant->id,
                'title' => $variant->title,
                'price' => $unitPrice,
                'image_url' => $variant->media[0]->url ?? null,
                'quantity' => $line->quantity,
                'subtotal' => $lineSubtotal,
            ];
        }

        return [
            'id' => $id,
            'currency' => DemoCatalogFixture::CURRENCY,
            'line_items' => $lines,
            'subtotal' => $subtotal,
            'discount_codes' => $discountCodes,
            'buyer' => $buyer !== null ? [
                'email' => $buyer->email,
                'first_name' => $buyer->firstName,
                'last_name' => $buyer->lastName,
                'phone_number' => $buyer->phoneNumber,
                'extensions' => $buyer->extensions,
            ] : null,
            'context' => $context !== null ? [
                'address_country' => $context->addressCountry,
                'language' => $context->language,
                'currency' => $context->currency,
            ] : null,
            'signals' => $signals?->values,
            'attribution' => $attribution?->values,
            'expires_at' => (new \DateTimeImmutable('+2 hours'))->format(\DateTimeInterface::ATOM),
        ];
    }

    /**
     * @param array<string, mixed> $record
     */
    private function hydrate(array $record, string $baseUri): Cart
    {
        $base = rtrim($baseUri, '/');
        $id = is_string($record['id'] ?? null) ? $record['id'] : 'cart';
        $currency = is_string($record['currency'] ?? null) ? $record['currency'] : DemoCatalogFixture::CURRENCY;
        $subtotal = is_int($record['subtotal'] ?? null) ? $record['subtotal'] : 0;

        $lineItems = [];
        $rawLines = is_array($record['line_items'] ?? null) ? $record['line_items'] : [];

        foreach ($rawLines as $raw) {
            if (! is_array($raw)) {
                continue;
            }

            $lineSubtotal = is_int($raw['subtotal'] ?? null) ? $raw['subtotal'] : 0;
            $lineItems[] = new LineItem(
                is_string($raw['id'] ?? null) ? $raw['id'] : 'line_1',
                new Item(
                    is_string($raw['item_id'] ?? null) ? $raw['item_id'] : 'sku',
                    is_string($raw['title'] ?? null) ? $raw['title'] : null,
                    is_int($raw['price'] ?? null) ? $raw['price'] : null,
                    null,
                    null,
                    is_string($raw['image_url'] ?? null) ? $raw['image_url'] : null,
                ),
                is_int($raw['quantity'] ?? null) ? max(1, $raw['quantity']) : 1,
                [
                    new Total('subtotal', $lineSubtotal),
                    new Total('total', $lineSubtotal),
                ],
            );
        }

        $codes = is_array($record['discount_codes'] ?? null) ? array_values(array_filter($record['discount_codes'], 'is_string')) : [];
        $applied = [];
        $messages = [];
        $discountAmount = 0;

        foreach ($codes as $code) {
            $resolved = $this->discounts->resolveCode(strtoupper(trim($code)), $subtotal);

            if ($resolved !== null) {
                $applied[] = $resolved;
                $discountAmount += $resolved->amount;
            } else {
                $messages[] = new Message(MessageType::Warning, sprintf('Discount code "%s" is not valid.', $code), 'discount_code_invalid', '$.discounts.codes');
            }
        }

        $discountAmount = min($subtotal, $discountAmount);
        $taxable = max(0, $subtotal - $discountAmount);
        $tax = (int) round($taxable * 0.08);
        $grandTotal = $taxable + $tax;

        $totals = [new Total('subtotal', $subtotal)];

        if ($discountAmount > 0) {
            $totals[] = new Total('discount', -$discountAmount);
        }

        $totals[] = new Total('tax', $tax);
        $totals[] = new Total('total', $grandTotal);

        $buyer = null;

        if (is_array($record['buyer'] ?? null)) {
            $b = $record['buyer'];
            /** @var array<string, mixed> $bExtensions */
            $bExtensions = is_array($b['extensions'] ?? null) ? $b['extensions'] : [];
            $buyer = new Buyer(
                is_string($b['first_name'] ?? null) ? $b['first_name'] : null,
                is_string($b['last_name'] ?? null) ? $b['last_name'] : null,
                is_string($b['email'] ?? null) ? $b['email'] : null,
                is_string($b['phone_number'] ?? null) ? $b['phone_number'] : null,
                $bExtensions,
            );
        }

        $ctx = null;

        if (is_array($record['context'] ?? null)) {
            $c = $record['context'];
            $ctx = new Context(
                addressCountry: is_string($c['address_country'] ?? null) ? $c['address_country'] : null,
                language: is_string($c['language'] ?? null) ? $c['language'] : null,
                currency: is_string($c['currency'] ?? null) ? $c['currency'] : null,
            );
        }

        $signals = null;

        if (is_array($record['signals'] ?? null)) {
            /** @var array<string, mixed> $sigValues */
            $sigValues = $record['signals'];
            $signals = new Signals($sigValues);
        }

        $attribution = null;

        if (is_array($record['attribution'] ?? null)) {
            $attrValues = [];

            foreach ($record['attribution'] as $k => $v) {
                if (is_string($k) && is_string($v)) {
                    $attrValues[$k] = $v;
                }
            }

            $attribution = new Attribution($attrValues);
        }

        $discounts = $codes !== [] ? new Discounts($codes, $applied) : null;
        $expiresAt = is_string($record['expires_at'] ?? null) ? new \DateTimeImmutable($record['expires_at']) : null;

        return new Cart(
            $id,
            $lineItems,
            $currency,
            $totals,
            $ctx,
            $signals,
            $attribution,
            $buyer,
            $discounts,
            null,
            $messages,
            [
                new Link('privacy_policy', $base . '/policies/privacy', 'Privacy Policy'),
                new Link('terms_of_service', $base . '/policies/terms', 'Terms of Service'),
            ],
            $this->catalog->defaultPolicies($baseUri),
            $base . '/ucp/embedded/cart/' . rawurlencode($id),
            $expiresAt,
            // The demo page takes no delegations, but it is embeddable.
            new EmbeddedSession(),
        );
    }
}
