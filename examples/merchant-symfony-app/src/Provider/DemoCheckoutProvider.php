<?php

declare(strict_types=1);

namespace Ucp\Example\Merchant\Provider;

use Ucp\Example\Merchant\Catalog\DemoCatalogFixture;
use Ucp\Example\Merchant\State\MerchantStateStore;
use Ucp\Sdk\Domain\Cart\AppliedDiscount;
use Ucp\Sdk\Domain\Cart\Discounts;
use Ucp\Sdk\Domain\Checkout\Checkout;
use Ucp\Sdk\Domain\Checkout\CheckoutCompleteCommand;
use Ucp\Sdk\Domain\Checkout\CheckoutCreateCommand;
use Ucp\Sdk\Domain\Checkout\CheckoutStatus;
use Ucp\Sdk\Domain\Checkout\CheckoutUpdateCommand;
use Ucp\Sdk\Domain\Checkout\OrderConfirmation;
use Ucp\Sdk\Domain\Checkout\Payment;
use Ucp\Sdk\Domain\Checkout\PaymentInstrument;
use Ucp\Sdk\Domain\Checkout\PaymentInstrumentDisplay;
use Ucp\Sdk\Domain\Checkout\PaymentOutcomeStatus;
use Ucp\Sdk\Domain\Checkout\PaymentSchedule;
use Ucp\Sdk\Domain\Checkout\PaymentTerm;
use Ucp\Sdk\Domain\Common\ActionInstance;
use Ucp\Sdk\Domain\Common\Actions;
use Ucp\Sdk\Domain\Common\Address;
use Ucp\Sdk\Domain\Common\Attribution;
use Ucp\Sdk\Domain\Common\Buyer;
use Ucp\Sdk\Domain\Common\BuyerConsent;
use Ucp\Sdk\Domain\Common\ConsentPurpose;
use Ucp\Sdk\Domain\Common\ConsentSegment;
use Ucp\Sdk\Domain\Common\Context;
use Ucp\Sdk\Domain\Common\Description;
use Ucp\Sdk\Domain\Common\EmbeddedSession;
use Ucp\Sdk\Domain\Common\Item;
use Ucp\Sdk\Domain\Common\LineItem;
use Ucp\Sdk\Domain\Common\Link;
use Ucp\Sdk\Domain\Common\Message;
use Ucp\Sdk\Domain\Common\MessageType;
use Ucp\Sdk\Domain\Common\PaymentContext;
use Ucp\Sdk\Domain\Common\Signals;
use Ucp\Sdk\Domain\Common\Total;
use Ucp\Sdk\Domain\Profile\PlatformProfile;
use Ucp\Sdk\Error\BusinessOutcomeException;
use Ucp\Sdk\Error\MessageSeverity;
use Ucp\Sdk\Error\ResourceNotFoundException;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Provider\CheckoutProviderInterface;
use Ucp\Sdk\Provider\PaymentHandlerInterface;
use Ucp\Sdk\Provider\PaymentProcessorInterface;

final class DemoCheckoutProvider implements CheckoutProviderInterface
{
    /**
     * @param iterable<PaymentHandlerInterface> $paymentHandlers
     */
    public function __construct(
        private readonly MerchantStateStore $store,
        private readonly DemoCatalogFixture $catalog,
        private readonly DemoDiscountProvider $discounts,
        private readonly iterable $paymentHandlers,
    ) {
    }

    public function create(CheckoutCreateCommand $command, RequestContext $context): Checkout
    {
        $baseUri = $context->config->protocol->baseUri;
        $id = $this->store->nextId('chk');

        $record = $this->store->transaction(function (array &$state) use ($id, $command, $context, $baseUri): array {
            $sourceLines = $command->lineItems;
            $discountCodes = $command->discountCodes;
            $buyer = $command->buyer;

            if ($command->cartId !== null && $command->cartId !== '') {
                $cart = $state['carts'][$command->cartId] ?? null;

                if (! is_array($cart)) {
                    throw ResourceNotFoundException::forResource('cart', $command->cartId);
                }

                $sourceLines = $this->linesFromCart($cart);

                // Codes the request did not name carry forward from the cart (discount.md,
                // "Cart-to-checkout continuity").
                if ($discountCodes === null && is_array($cart['discount_codes'] ?? null)) {
                    $discountCodes = array_values(array_filter($cart['discount_codes'], 'is_string'));
                }
            }

            $record = $this->buildRecord(
                $id,
                $sourceLines,
                $buyer,
                $command->context,
                $command->signals,
                $command->attribution,
                $command->payment,
                $command->extensions,
                $discountCodes ?? [],
                $context,
                $baseUri,
            );
            $state['checkouts'][$id] = $record;

            return $record;
        });

        return $this->hydrate($record, $baseUri);
    }

    public function get(string $id, RequestContext $context): Checkout
    {
        $record = $this->store->read(static fn (array $state): ?array => $state['checkouts'][$id] ?? null);

        if ($record === null) {
            throw ResourceNotFoundException::forResource('checkout', $id);
        }

        return $this->hydrate($record, $context->config->protocol->baseUri);
    }

    public function update(CheckoutUpdateCommand $command, RequestContext $context): Checkout
    {
        $baseUri = $context->config->protocol->baseUri;

        $record = $this->store->transaction(function (array &$state) use ($command, $context, $baseUri): array {
            $existing = $state['checkouts'][$command->id] ?? null;

            if (! is_array($existing)) {
                throw ResourceNotFoundException::forResource('checkout', $command->id);
            }

            $status = is_string($existing['status'] ?? null) ? $existing['status'] : CheckoutStatus::Incomplete->value;

            if ($status === CheckoutStatus::Completed->value || $status === CheckoutStatus::Canceled->value) {
                throw new BusinessOutcomeException('checkout_immutable', sprintf('Checkout "%s" is %s and cannot be modified.', $command->id, $status));
            }

            // An update without `discounts.codes` keeps the submitted codes; `[]` clears them.
            $discountCodes = $command->discountCodes ?? $this->storedDiscountCodes($existing);
            $updated = $this->buildRecord(
                $command->id,
                $command->lineItems,
                $command->buyer,
                $command->context,
                $command->signals,
                $command->attribution,
                $command->payment,
                $command->extensions,
                $discountCodes,
                $context,
                $baseUri,
            );
            $state['checkouts'][$command->id] = $updated;

            return $updated;
        });

        return $this->hydrate($record, $baseUri);
    }

    public function complete(CheckoutCompleteCommand $command, RequestContext $context): Checkout
    {
        $baseUri = $context->config->protocol->baseUri;
        $base = rtrim($baseUri, '/');

        $record = $this->store->transaction(function (array &$state) use ($command, $context, $baseUri, $base): array {
            $existing = $state['checkouts'][$command->id] ?? null;

            if (! is_array($existing)) {
                throw ResourceNotFoundException::forResource('checkout', $command->id);
            }

            $status = is_string($existing['status'] ?? null) ? $existing['status'] : CheckoutStatus::Incomplete->value;

            if ($status === CheckoutStatus::Completed->value) {
                return $existing;
            }

            if ($status === CheckoutStatus::Canceled->value) {
                throw new BusinessOutcomeException('checkout_immutable', sprintf('Checkout "%s" was canceled.', $command->id));
            }

            $existing['payment'] = $this->serializePayment($command->payment);

            if ($command->buyer !== null) {
                $existing['buyer'] = $this->serializeBuyer($command->buyer);
            }

            $checkout = $this->hydrate($existing, $baseUri);
            $collectedActions = [];

            foreach ($command->payment->instruments as $instrument) {
                $handler = $this->matchHandler($instrument);

                if ($handler === null) {
                    throw new BusinessOutcomeException('payment_failed', sprintf('No payment handler accepts instrument "%s".', $instrument->handlerId));
                }

                $outcome = $handler->process($checkout, $instrument, $context);

                if ($outcome->status === PaymentOutcomeStatus::Declined) {
                    throw new BusinessOutcomeException('payment_failed', sprintf('Payment instrument "%s" was declined.', $instrument->id));
                }

                if ($outcome->status === PaymentOutcomeStatus::RequiresAction) {
                    foreach ($outcome->actions->byKey as $type => $instances) {
                        foreach ($instances as $instance) {
                            $collectedActions[] = ['type' => $type, 'id' => $instance->id, 'config' => $instance->config];
                        }
                    }
                }
            }

            if ($collectedActions !== []) {
                $existing['status'] = CheckoutStatus::RequiresEscalation->value;
                $existing['actions'] = $collectedActions;
                $existing['continue_url'] = $base . '/ucp/embedded/checkout/' . rawurlencode($command->id);
                $state['checkouts'][$command->id] = $existing;

                return $existing;
            }

            $orderId = $this->store->nextId('ord');
            $permalinkUrl = $base . '/orders/' . rawurlencode($orderId);
            $state['orders'][$orderId] = $this->buildOrderRecord($orderId, $existing, $permalinkUrl);

            $existing['status'] = CheckoutStatus::Completed->value;
            $existing['actions'] = [];
            $existing['order'] = ['id' => $orderId, 'permalink_url' => $permalinkUrl];
            $state['checkouts'][$command->id] = $existing;

            return $existing;
        });

        return $this->hydrate($record, $baseUri);
    }

    public function cancel(string $id, RequestContext $context): Checkout
    {
        $baseUri = $context->config->protocol->baseUri;

        $record = $this->store->transaction(static function (array &$state) use ($id): array {
            $existing = $state['checkouts'][$id] ?? null;

            if (! is_array($existing)) {
                throw ResourceNotFoundException::forResource('checkout', $id);
            }

            if (($existing['status'] ?? null) === CheckoutStatus::Completed->value) {
                throw new BusinessOutcomeException('checkout_immutable', sprintf('Completed checkout "%s" cannot be canceled.', $id));
            }

            $existing['status'] = CheckoutStatus::Canceled->value;
            $state['checkouts'][$id] = $existing;

            return $existing;
        });

        return $this->hydrate($record, $baseUri);
    }

    private function matchHandler(PaymentInstrument $instrument): ?PaymentProcessorInterface
    {
        foreach ($this->paymentHandlers as $handler) {
            if ($handler instanceof PaymentProcessorInterface && $handler->supports($instrument)) {
                return $handler;
            }
        }

        return null;
    }

    /**
     * @param list<LineItem>            $inputs
     * @param array<string, mixed>      $extensions
     * @param list<string>              $discountCodes
     *
     * @return array<string, mixed>
     */
    private function buildRecord(
        string $id,
        array $inputs,
        ?Buyer $buyer,
        ?Context $reqContext,
        ?Signals $signals,
        ?Attribution $attribution,
        ?Payment $payment,
        array $extensions,
        array $discountCodes,
        RequestContext $context,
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

        $selectedMethod = $this->selectedFulfillmentMethod($extensions);
        $shippingCost = match ($selectedMethod) {
            'express' => 1500,
            'pickup_berlin', 'pickup_munich' => 0,
            default => 500,
        };

        $appliedDiscounts = [];
        $messages = [];
        $discountAmount = 0;

        foreach ($discountCodes as $code) {
            $resolved = $this->discounts->resolveCode(strtoupper(trim($code)), $subtotal);

            if ($resolved !== null) {
                $appliedDiscounts[] = [
                    'title' => $resolved->title,
                    'amount' => $resolved->amount,
                    'code' => $resolved->code,
                    'method' => $resolved->method,
                    'priority' => $resolved->priority,
                ];
                $discountAmount += $resolved->amount;
            } else {
                $messages[] = [
                    'type' => 'warning',
                    'code' => 'discount_code_invalid',
                    'content' => sprintf('Discount code "%s" is not valid.', $code),
                    'path' => '$.discounts.codes',
                ];
            }
        }

        $discountAmount = min($subtotal, $discountAmount);
        $taxable = max(0, $subtotal - $discountAmount);
        $tax = (int) round($taxable * 0.08);
        $grandTotal = $taxable + $shippingCost + $tax;

        $normalizedExtensions = $extensions;
        $normalizedExtensions['fulfillment'] = $this->buildFulfillmentExtension($selectedMethod, $lines, $extensions);


        // The demo needs no buyer details: `buyer` is optional on create and update in both releases.
        // A host that does need one keeps the checkout incomplete and says so with
        // `Message::fieldRequired()`; see docs/mapping-flow.md.
        $status = CheckoutStatus::ReadyForComplete->value;
        $platformProfile = $context->attribute(RequestContext::ATTR_PLATFORM_PROFILE);

        return [
            'id' => $id,
            'status' => $status,
            'currency' => DemoCatalogFixture::CURRENCY,
            'line_items' => $lines,
            'subtotal' => $subtotal,
            'discount' => $discountAmount,
            'shipping' => $shippingCost,
            'tax' => $tax,
            'total' => $grandTotal,
            'buyer' => $buyer !== null ? $this->serializeBuyer($buyer) : null,
            'context' => $reqContext !== null ? $this->serializeContext($reqContext) : null,
            'signals' => $signals?->values,
            'attribution' => $attribution?->values,
            'payment' => $payment !== null ? $this->serializePayment($payment) : ['instruments' => [], 'selected_term_id' => null],
            'extensions' => $normalizedExtensions,
            'discounts' => $discountCodes === [] ? null : ['codes' => $discountCodes, 'applied' => $appliedDiscounts],
            'messages' => $messages,
            'actions' => [],
            'order' => null,
            'platform_id' => $platformProfile instanceof PlatformProfile ? $platformProfile->uri : null,
            'continue_url' => rtrim($baseUri, '/') . '/ucp/embedded/checkout/' . rawurlencode($id),
            'expires_at' => (new \DateTimeImmutable('+2 hours'))->format(\DateTimeInterface::ATOM),
        ];
    }

    /**
     * @param array<string, mixed> $record
     */
    private function hydrate(array $record, string $baseUri): Checkout
    {
        $base = rtrim($baseUri, '/');
        $id = is_string($record['id'] ?? null) ? $record['id'] : 'chk';
        $status = CheckoutStatus::tryFrom(is_string($record['status'] ?? null) ? $record['status'] : '') ?? CheckoutStatus::Incomplete;
        $currency = is_string($record['currency'] ?? null) ? $record['currency'] : DemoCatalogFixture::CURRENCY;

        $lineItems = [];

        foreach (is_array($record['line_items'] ?? null) ? $record['line_items'] : [] as $raw) {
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
                    imageUrl: is_string($raw['image_url'] ?? null) ? $raw['image_url'] : null,
                ),
                is_int($raw['quantity'] ?? null) ? max(1, $raw['quantity']) : 1,
                [new Total('subtotal', $lineSubtotal), new Total('total', $lineSubtotal)],
            );
        }

        $subtotal = is_int($record['subtotal'] ?? null) ? $record['subtotal'] : 0;
        $discount = is_int($record['discount'] ?? null) ? $record['discount'] : 0;
        $shipping = is_int($record['shipping'] ?? null) ? $record['shipping'] : 0;
        $tax = is_int($record['tax'] ?? null) ? $record['tax'] : 0;
        $total = is_int($record['total'] ?? null) ? $record['total'] : 0;

        $totals = [new Total('subtotal', $subtotal)];

        if ($discount > 0) {
            $totals[] = new Total('discount', -$discount);
        }

        $totals[] = new Total('fulfillment', $shipping);
        $totals[] = new Total('tax', $tax);
        $totals[] = new Total('total', $total);

        $actions = [];

        foreach (is_array($record['actions'] ?? null) ? $record['actions'] : [] as $rawAction) {
            if (is_array($rawAction) && is_string($rawAction['type'] ?? null) && is_string($rawAction['id'] ?? null)) {
                /** @var array<string, mixed> $cfg */
                $cfg = is_array($rawAction['config'] ?? null) ? $rawAction['config'] : [];
                $actions[$rawAction['type']][] = new ActionInstance($rawAction['id'], $cfg);
            }
        }

        $messages = [];

        foreach (is_array($record['messages'] ?? null) ? $record['messages'] : [] as $rawMsg) {
            $type = is_array($rawMsg) && is_string($rawMsg['type'] ?? null) ? MessageType::tryFrom($rawMsg['type']) : null;

            if ($type !== null && is_string($rawMsg['content'] ?? null)) {
                $messages[] = new Message(
                    $type,
                    $rawMsg['content'],
                    is_string($rawMsg['code'] ?? null) ? $rawMsg['code'] : null,
                    is_string($rawMsg['path'] ?? null) ? $rawMsg['path'] : null,
                    severity: is_string($rawMsg['severity'] ?? null) ? MessageSeverity::tryFrom($rawMsg['severity']) : null,
                );
            }
        }

        /** @var array<string, mixed> $rawPayment */
        $rawPayment = is_array($record['payment'] ?? null) ? $record['payment'] : [];
        $payment = $this->hydratePayment($rawPayment, $total);

        $buyer = null;

        if (is_array($record['buyer'] ?? null)) {
            /** @var array<string, mixed> $rawBuyer */
            $rawBuyer = $record['buyer'];
            $buyer = $this->hydrateBuyer($rawBuyer);
        }

        /** @var array<string, mixed>|null $rawContext */
        $rawContext = is_array($record['context'] ?? null) ? $record['context'] : null;
        $reqContext = $rawContext !== null ? $this->hydrateContext($rawContext) : null;
        /** @var array<string, mixed>|null $rawSignals */
        $rawSignals = is_array($record['signals'] ?? null) ? $record['signals'] : null;
        $signals = $rawSignals !== null ? new Signals($rawSignals) : null;
        $attribution = is_array($record['attribution'] ?? null)
            ? new Attribution(array_filter($record['attribution'], static fn (mixed $value, int|string $key): bool => is_string($key) && is_string($value), ARRAY_FILTER_USE_BOTH))
            : null;
        $order = is_array($record['order'] ?? null) && is_string($record['order']['id'] ?? null) && is_string($record['order']['permalink_url'] ?? null)
            ? new OrderConfirmation($record['order']['id'], $record['order']['permalink_url'])
            : null;
        /** @var array<string, mixed> $extensions */
        $extensions = is_array($record['extensions'] ?? null) ? $record['extensions'] : [];

        return new Checkout(
            $id,
            $status,
            $currency,
            $lineItems,
            $totals,
            [
                new Link('privacy_policy', $base . '/policies/privacy', 'Privacy Policy'),
                new Link('terms_of_service', $base . '/policies/terms', 'Terms of Service'),
            ],
            $buyer,
            $reqContext,
            $signals,
            $attribution,
            $actions !== [] ? new Actions($actions) : null,
            $messages,
            [],
            is_string($record['expires_at'] ?? null) ? $record['expires_at'] : null,
            is_string($record['continue_url'] ?? null) ? $record['continue_url'] : $base . '/ucp/embedded/checkout/' . rawurlencode($id),
            $payment,
            $order,
            null,
            $extensions,
            $this->hydrateDiscounts($record),
            // The demo page takes no delegations, but it is embeddable.
            new EmbeddedSession(),
        );
    }

    /**
     * @param array<string, mixed> $cart
     *
     * @return list<LineItem>
     */
    private function linesFromCart(array $cart): array
    {
        $result = [];

        foreach (is_array($cart['line_items'] ?? null) ? $cart['line_items'] : [] as $raw) {
            if (is_array($raw) && is_string($raw['item_id'] ?? null) && is_int($raw['quantity'] ?? null)) {
                $result[] = new LineItem(is_string($raw['id'] ?? null) ? $raw['id'] : null, new Item($raw['item_id']), max(1, $raw['quantity']));
            }
        }

        return $result;
    }

    /**
     * @param array<array-key, mixed> $record
     *
     * @return list<string>
     */
    private function storedDiscountCodes(array $record): array
    {
        $discounts = $record['discounts'] ?? null;

        if (! is_array($discounts) || ! is_array($discounts['codes'] ?? null)) {
            return [];
        }

        return array_values(array_filter($discounts['codes'], 'is_string'));
    }

    /**
     * @param array<array-key, mixed> $record
     */
    private function hydrateDiscounts(array $record): ?Discounts
    {
        $discounts = $record['discounts'] ?? null;

        if (! is_array($discounts)) {
            return null;
        }

        $applied = [];
        foreach (is_array($discounts['applied'] ?? null) ? $discounts['applied'] : [] as $row) {
            if (is_array($row) && is_string($row['title'] ?? null) && is_int($row['amount'] ?? null)) {
                $applied[] = new AppliedDiscount(
                    $row['title'],
                    $row['amount'],
                    is_string($row['code'] ?? null) ? $row['code'] : null,
                    method: is_string($row['method'] ?? null) ? $row['method'] : null,
                    priority: is_int($row['priority'] ?? null) ? $row['priority'] : null,
                );
            }
        }

        return new Discounts($this->storedDiscountCodes($record), $applied);
    }

    /**
     * @param array<string, mixed> $extensions
     */
    private function selectedFulfillmentMethod(array $extensions): string
    {
        $fulfillment = $extensions['fulfillment'] ?? null;

        if (is_array($fulfillment) && is_array($fulfillment['methods'] ?? null)) {
            foreach ($fulfillment['methods'] as $method) {
                if (is_array($method) && is_array($method['groups'] ?? null)) {
                    foreach ($method['groups'] as $group) {
                        if (is_array($group) && is_string($group['selected_option_id'] ?? null)) {
                            return $group['selected_option_id'];
                        }
                    }
                }
            }
        }

        return 'standard';
    }

    /**
     * @param list<array<string, mixed>> $lines
     * @param array<string, mixed>       $extensions
     *
     * @return array<string, mixed>
     */
    private function buildFulfillmentExtension(string $selectedOption, array $lines, array $extensions): array
    {
        $lineIds = array_map(static fn (array $line): string => is_string($line['id'] ?? null) ? $line['id'] : 'line_1', $lines);
        $isPickup = str_starts_with($selectedOption, 'pickup_');

        $existingDest = null;

        if (is_array($extensions['fulfillment'] ?? null) && is_array($extensions['fulfillment']['methods'] ?? null)) {
            $first = $extensions['fulfillment']['methods'][0] ?? null;

            if (is_array($first) && is_array($first['destinations'] ?? null)) {
                $existingDest = $first['destinations'];
            }
        }

        $options = $isPickup
            ? [
                ['id' => 'pickup_berlin', 'title' => 'Berlin Mitte Flagship Pickup', 'totals' => [['type' => 'total', 'amount' => 0]]],
                ['id' => 'pickup_munich', 'title' => 'Munich Marienplatz Store Pickup', 'totals' => [['type' => 'total', 'amount' => 0]]],
            ]
            : [
                ['id' => 'standard', 'title' => 'Standard Shipping (3-5 days)', 'totals' => [['type' => 'total', 'amount' => 500]]],
                ['id' => 'express', 'title' => 'Express Shipping (1-2 days)', 'totals' => [['type' => 'total', 'amount' => 1500]]],
            ];

        $method = [
            'id' => 'method_1',
            'type' => $isPickup ? 'pickup' : 'shipping',
            'line_item_ids' => $lineIds,
            'groups' => [[
                'id' => 'group_1',
                'line_item_ids' => $lineIds,
                'selected_option_id' => $selectedOption,
                'options' => $options,
            ]],
        ];

        if ($existingDest !== null) {
            $method['destinations'] = $existingDest;
        }

        return ['methods' => [$method]];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeBuyer(Buyer $buyer): array
    {
        $purposes = [];

        if ($buyer->consent !== null) {
            foreach ($buyer->consent->purposes as $purpose) {
                $purposes[] = [
                    'key' => $purpose->key,
                    'granted' => $purpose->granted,
                    'source' => $purpose->source,
                    'description' => $purpose->description,
                    'segments' => array_map(static fn (ConsentSegment $segment): array => [
                        'key' => $segment->key,
                        'granted' => $segment->granted,
                        'source' => $segment->source,
                        'description' => $segment->description,
                    ], $purpose->segments),
                ];
            }
        }

        return [
            'first_name' => $buyer->firstName,
            'last_name' => $buyer->lastName,
            'email' => $buyer->email,
            'phone_number' => $buyer->phoneNumber,
            'consent' => $buyer->consent !== null ? $purposes : null,
            'extra' => $buyer->extensions,
        ];
    }

    /**
     * The demo state is a JSON file, so the context is stored as plain data and rebuilt on read.
     *
     * @return array<string, mixed>
     */
    private function serializeContext(Context $context): array
    {
        return [
            'address_country' => $context->addressCountry,
            'address_region' => $context->addressRegion,
            'postal_code' => $context->postalCode,
            'location' => $context->location,
            'intent' => $context->intent,
            'language' => $context->language,
            'currency' => $context->currency,
            'eligibility' => $context->eligibility,
            'payment' => array_map(static fn (PaymentContext $payment): array => ['handler' => $payment->handler, 'types' => $payment->types], $context->payment),
            'extensions' => $context->extensions,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    private function hydrateContext(array $data): Context
    {
        $string = static fn (string $key): ?string => is_string($data[$key] ?? null) ? $data[$key] : null;
        $strings = static fn (mixed $values): array => is_array($values) ? array_values(array_filter($values, is_string(...))) : [];
        $payment = [];

        foreach (is_array($data['payment'] ?? null) ? $data['payment'] : [] as $entry) {
            if (is_array($entry) && is_string($entry['handler'] ?? null)) {
                $payment[] = new PaymentContext($entry['handler'], $strings($entry['types'] ?? null));
            }
        }

        /** @var array<string, mixed> $extensions */
        $extensions = is_array($data['extensions'] ?? null) ? $data['extensions'] : [];

        return new Context(
            $string('address_country'),
            $string('address_region'),
            $string('postal_code'),
            $string('location'),
            $string('intent'),
            $string('language'),
            $string('currency'),
            $strings($data['eligibility'] ?? null),
            $payment,
            $extensions,
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    private function hydrateBuyer(array $data): Buyer
    {
        $consent = null;

        if (is_array($data['consent'] ?? null)) {
            $purposes = [];

            foreach ($data['consent'] as $entry) {
                if (is_array($entry) && is_string($entry['key'] ?? null) && is_bool($entry['granted'] ?? null)) {
                    $segments = [];
                    foreach (is_array($entry['segments'] ?? null) ? $entry['segments'] : [] as $segment) {
                        if (is_array($segment) && is_string($segment['key'] ?? null) && is_bool($segment['granted'] ?? null)) {
                            $segments[] = new ConsentSegment(
                                $segment['key'],
                                $segment['granted'],
                                is_string($segment['source'] ?? null) ? $segment['source'] : null,
                                is_string($segment['description'] ?? null) ? $segment['description'] : null,
                            );
                        }
                    }

                    $purposes[] = new ConsentPurpose(
                        $entry['key'],
                        $entry['granted'],
                        is_string($entry['source'] ?? null) ? $entry['source'] : null,
                        is_string($entry['description'] ?? null) ? $entry['description'] : null,
                        [],
                        $segments,
                    );
                }
            }

            $consent = new BuyerConsent($purposes);
        }

        /** @var array<string, mixed> $extra */
        $extra = is_array($data['extra'] ?? null) ? $data['extra'] : [];

        return new Buyer(
            is_string($data['first_name'] ?? null) ? $data['first_name'] : null,
            is_string($data['last_name'] ?? null) ? $data['last_name'] : null,
            is_string($data['email'] ?? null) ? $data['email'] : null,
            is_string($data['phone_number'] ?? null) ? $data['phone_number'] : null,
            $extra,
            $consent,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function serializePayment(Payment $payment): array
    {
        $instruments = [];

        foreach ($payment->instruments as $instrument) {
            $instruments[] = [
                'id' => $instrument->id,
                'handler_id' => $instrument->handlerId,
                'type' => $instrument->type,
                'display' => $instrument->display !== null ? [
                    'brand' => $instrument->display->brand,
                    'last_digits' => $instrument->display->lastDigits,
                    'expiry_month' => $instrument->display->expiryMonth,
                    'expiry_year' => $instrument->display->expiryYear,
                    'card_art' => $instrument->display->cardArt,
                    'extra' => $instrument->display->extra,
                ] : null,
                'selected' => $instrument->selected,
                'amount' => $instrument->amount,
                'network' => $instrument->network,
                'billing_address' => $instrument->billingAddress !== null ? [
                    'street_address' => $instrument->billingAddress->streetAddress,
                    'address_locality' => $instrument->billingAddress->addressLocality,
                    'address_region' => $instrument->billingAddress->addressRegion,
                    'postal_code' => $instrument->billingAddress->postalCode,
                    'address_country' => $instrument->billingAddress->addressCountry,
                ] : null,
                'extra' => $instrument->extra,
            ];
        }

        return [
            'instruments' => $instruments,
            'selected_term_id' => $payment->selectedTermId,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    private function hydratePayment(array $data, int $total): Payment
    {
        $instruments = [];

        foreach (is_array($data['instruments'] ?? null) ? $data['instruments'] : [] as $raw) {
            if (! is_array($raw) || ! is_string($raw['id'] ?? null) || ! is_string($raw['handler_id'] ?? null) || ! is_string($raw['type'] ?? null)) {
                continue;
            }

            $display = null;

            if (is_array($raw['display'] ?? null)) {
                $d = $raw['display'];
                /** @var array<string, mixed> $dExtra */
                $dExtra = is_array($d['extra'] ?? null) ? $d['extra'] : [];
                $display = new PaymentInstrumentDisplay(
                    is_string($d['brand'] ?? null) ? $d['brand'] : null,
                    is_string($d['last_digits'] ?? null) ? $d['last_digits'] : null,
                    is_int($d['expiry_month'] ?? null) ? $d['expiry_month'] : null,
                    is_int($d['expiry_year'] ?? null) ? $d['expiry_year'] : null,
                    is_string($d['card_art'] ?? null) ? $d['card_art'] : null,
                    $dExtra,
                );
            }

            $billing = null;

            if (is_array($raw['billing_address'] ?? null)) {
                $b = $raw['billing_address'];
                $billing = new Address(
                    streetAddress: is_string($b['street_address'] ?? null) ? $b['street_address'] : null,
                    addressLocality: is_string($b['address_locality'] ?? null) ? $b['address_locality'] : null,
                    addressRegion: is_string($b['address_region'] ?? null) ? $b['address_region'] : null,
                    addressCountry: is_string($b['address_country'] ?? null) ? $b['address_country'] : null,
                    postalCode: is_string($b['postal_code'] ?? null) ? $b['postal_code'] : null,
                );
            }

            /** @var array<string, mixed> $extra */
            $extra = is_array($raw['extra'] ?? null) ? $raw['extra'] : [];
            $instruments[] = new PaymentInstrument(
                $raw['id'],
                $raw['handler_id'],
                $raw['type'],
                null,
                $display,
                $billing,
                is_bool($raw['selected'] ?? null) ? $raw['selected'] : null,
                is_int($raw['amount'] ?? null) ? $raw['amount'] : null,
                is_string($raw['network'] ?? null) ? $raw['network'] : null,
                $extra,
            );
        }

        $dueAt = (new \DateTimeImmutable('+30 days'))->format(\DateTimeInterface::ATOM);
        $terms = [
            new PaymentTerm('due_now', 'Pay in full today', [
                new PaymentSchedule('sched_now', 'due_on_receipt', Description::plain('Full amount due at checkout'), $total),
            ]),
            new PaymentTerm('net_30', 'Net 30 Business Terms', [
                new PaymentSchedule('sched_net30', 'deferred', Description::plain('Invoice due in 30 days'), $total, $dueAt),
            ]),
        ];

        $selectedTermId = is_string($data['selected_term_id'] ?? null) ? $data['selected_term_id'] : null;

        return new Payment($instruments, $terms, $selectedTermId);
    }

    /**
     * @param array<string, mixed> $checkoutRecord
     *
     * @return array<string, mixed>
     */
    private function buildOrderRecord(string $orderId, array $checkoutRecord, string $permalinkUrl): array
    {
        $orderLines = [];

        foreach (is_array($checkoutRecord['line_items'] ?? null) ? $checkoutRecord['line_items'] : [] as $line) {
            if (! is_array($line)) {
                continue;
            }

            $qty = is_int($line['quantity'] ?? null) ? max(1, $line['quantity']) : 1;
            $orderLines[] = [
                'id' => is_string($line['id'] ?? null) ? $line['id'] : 'line_1',
                'item_id' => is_string($line['item_id'] ?? null) ? $line['item_id'] : 'sku',
                'title' => is_string($line['title'] ?? null) ? $line['title'] : 'Item',
                'price' => is_int($line['price'] ?? null) ? $line['price'] : 0,
                'image_url' => is_string($line['image_url'] ?? null) ? $line['image_url'] : null,
                'original' => $qty,
                'total' => $qty,
                'fulfilled' => 0,
                'subtotal' => is_int($line['subtotal'] ?? null) ? $line['subtotal'] : 0,
            ];
        }

        return [
            'id' => $orderId,
            'checkout_id' => is_string($checkoutRecord['id'] ?? null) ? $checkoutRecord['id'] : 'chk',
            'permalink_url' => $permalinkUrl,
            'currency' => is_string($checkoutRecord['currency'] ?? null) ? $checkoutRecord['currency'] : DemoCatalogFixture::CURRENCY,
            'platform_id' => is_string($checkoutRecord['platform_id'] ?? null) ? $checkoutRecord['platform_id'] : null,
            'line_items' => $orderLines,
            'subtotal' => is_int($checkoutRecord['subtotal'] ?? null) ? $checkoutRecord['subtotal'] : 0,
            'discount' => is_int($checkoutRecord['discount'] ?? null) ? $checkoutRecord['discount'] : 0,
            'shipping' => is_int($checkoutRecord['shipping'] ?? null) ? $checkoutRecord['shipping'] : 0,
            'tax' => is_int($checkoutRecord['tax'] ?? null) ? $checkoutRecord['tax'] : 0,
            'total' => is_int($checkoutRecord['total'] ?? null) ? $checkoutRecord['total'] : 0,
            'events' => [],
        ];
    }
}
