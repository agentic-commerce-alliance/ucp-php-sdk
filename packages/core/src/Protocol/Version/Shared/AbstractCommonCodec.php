<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol\Version\Shared;

use Ucp\Sdk\Domain\Cart\AppliedDiscount;
use Ucp\Sdk\Domain\Cart\DiscountAllocation;
use Ucp\Sdk\Domain\Cart\Discounts;
use Ucp\Sdk\Domain\Common\ActionInstance;
use Ucp\Sdk\Domain\Common\Actions;
use Ucp\Sdk\Domain\Common\Attribution;
use Ucp\Sdk\Domain\Common\Buyer;
use Ucp\Sdk\Domain\Common\Context;
use Ucp\Sdk\Domain\Common\Description;
use Ucp\Sdk\Domain\Common\Item;
use Ucp\Sdk\Domain\Common\JsonObject;
use Ucp\Sdk\Domain\Common\LineItem;
use Ucp\Sdk\Domain\Common\Link;
use Ucp\Sdk\Domain\Common\Measure;
use Ucp\Sdk\Domain\Common\Media;
use Ucp\Sdk\Domain\Common\Message;
use Ucp\Sdk\Domain\Common\Money;
use Ucp\Sdk\Domain\Common\PaymentContext;
use Ucp\Sdk\Domain\Common\Policy;
use Ucp\Sdk\Domain\Common\QuantityUnit;
use Ucp\Sdk\Domain\Common\Signals;
use Ucp\Sdk\Domain\Common\Total;
use Ucp\Sdk\Domain\Common\Unit;
use Ucp\Sdk\Domain\Common\UnitPrice;

/**
 * Wire mapping of the models both protocol versions share. The two versions agree on almost all
 * of it; the three places they differ are hooks the version classes answer.
 *
 * Encoding turns a canonical model into the JSON-ready array a response carries and leaves out
 * every member that has no value. Decoding turns a validated request fragment into the model.
 */
abstract class AbstractCommonCodec
{
    /**
     * Whether `quantity_unit` and the structured `unit_price` (a `Unit` with `scale` and
     * `display_text`) exist. 2026-04-08 has only a bare unit code on `unit_price`.
     */
    abstract public function carriesStructuredUnits(): bool;

    /**
     * Whether the `actions` and `policies` response members exist (2026-08-25 only).
     */
    abstract public function carriesActionsAndPolicies(): bool;

    /**
     * Whether `context.location` is a modelled member (2026-08-25 only). In 2026-04-08 the
     * member is just another extension key.
     */
    abstract public function carriesContextLocation(): bool;

    /**
     * Whether `link.json` defines `id` (2026-08-25).
     */
    abstract protected function carriesLinkId(): bool;

    /**
     * @return array{amount: int, currency: string}
     */
    public function encodeMoney(Money $money): array
    {
        return ['amount' => $money->amount, 'currency' => $money->currency];
    }

    /**
     * @return array<string, string>
     */
    public function encodeDescription(Description $description): array
    {
        return array_filter(['plain' => $description->plain, 'html' => $description->html, 'markdown' => $description->markdown], static fn (?string $value): bool => $value !== null);
    }

    /**
     * @return array<string, mixed>
     */
    public function encodeMedia(Media $media): array
    {
        return self::compact([
            'type' => $media->type,
            'url' => $media->url,
            'name' => $media->name,
            'alt_text' => $media->altText,
            'width' => $media->width,
            'height' => $media->height,
            'duration' => $media->duration,
            'preview' => $media->preview === null ? null : self::compact(['url' => $media->preview->url, 'width' => $media->preview->width, 'height' => $media->preview->height]),
            'sources' => $media->sources === [] ? null : array_map(static fn ($source): array => self::compact([
                'url' => $source->url,
                'mime_type' => $source->mimeType,
                'format' => $source->format,
                'width' => $source->width,
                'height' => $source->height,
                'filesize' => $source->filesize,
            ]), $media->sources),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function encodeLink(Link $link): array
    {
        return self::compact([
            'id' => $this->carriesLinkId() ? $link->id : null,
            'type' => $link->type,
            'url' => $link->url,
            'title' => $link->title,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function encodeMessage(Message $message): array
    {
        return self::compact([
            'type' => $message->type->value,
            'code' => $message->code,
            'path' => $message->path,
            'content_type' => $message->contentType === 'plain' ? null : $message->contentType,
            'content' => $message->content,
            'severity' => $message->severity?->value,
            'presentation' => $message->presentation,
            'image_url' => $message->imageUrl,
            'url' => $message->url,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function encodeTotal(Total $total): array
    {
        return self::compact([
            'type' => $total->type,
            'display_text' => $total->displayText,
            'amount' => $total->amount,
            'lines' => $total->lines === [] ? null : array_map(static fn ($line): array => ['display_text' => $line->displayText, 'amount' => $line->amount], $total->lines),
        ]);
    }

    /**
     * @param list<Total> $totals
     *
     * @return list<array<string, mixed>>
     */
    public function encodeTotals(array $totals): array
    {
        return array_map($this->encodeTotal(...), $totals);
    }

    /**
     * @return array<string, mixed>
     */
    public function encodeItem(Item $item): array
    {
        return self::compact([
            'id' => $item->id,
            'title' => $item->title,
            'price' => $item->price,
            'list_price' => $item->listPrice,
            'quantity_unit' => $item->quantityUnit !== null && $this->carriesStructuredUnits() ? $this->encodeQuantityUnit($item->quantityUnit) : null,
            'unit_price' => $item->unitPrice === null ? null : $this->encodeUnitPrice($item->unitPrice),
            'image_url' => $item->imageUrl,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function encodeLineItem(LineItem $line): array
    {
        return self::compact([
            'id' => $line->id,
            'item' => $this->encodeItem($line->item),
            'quantity' => $line->quantity,
            'totals' => $this->encodeTotals($line->totals),
            'parent_id' => $line->parentId,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function encodeUnit(Unit $unit): array
    {
        return ['unit' => $unit->code, 'scale' => $unit->scale, 'display_text' => $unit->displayText];
    }

    /**
     * @return array<string, mixed>
     */
    public function encodeQuantityUnit(QuantityUnit $quantityUnit): array
    {
        return $this->encodeUnit($quantityUnit->unit) + ['increment' => $quantityUnit->increment];
    }

    /**
     * @return array<string, mixed>
     */
    public function encodeUnitPrice(UnitPrice $unitPrice): array
    {
        $structured = $this->carriesStructuredUnits();

        return $this->encodeMoney($unitPrice->price) + [
            'measure' => $structured ? $this->encodeMeasure($unitPrice->measure) : ['value' => $unitPrice->measure->value, 'unit' => $unitPrice->measure->unit->code],
            'reference' => $structured ? $this->encodeMeasure($unitPrice->reference) : ['value' => $unitPrice->reference->value, 'unit' => $unitPrice->reference->unit->code],
        ];
    }

    /**
     * @return array<string, mixed>|JsonObject
     */
    public function encodeBuyer(Buyer $buyer): array|JsonObject
    {
        return self::objectOrEmpty($buyer->extensions + self::compact([
            'first_name' => $buyer->firstName,
            'last_name' => $buyer->lastName,
            'email' => $buyer->email,
            'phone_number' => $buyer->phoneNumber,
        ]));
    }

    /**
     * @return array<string, mixed>|JsonObject
     */
    public function encodeContext(Context $context): array|JsonObject
    {
        return self::objectOrEmpty($context->extensions + self::compact([
            'address_country' => $context->addressCountry,
            'address_region' => $context->addressRegion,
            'postal_code' => $context->postalCode,
            'location' => $this->carriesContextLocation() ? $context->location : null,
            'intent' => $context->intent,
            'language' => $context->language,
            'currency' => $context->currency,
            'eligibility' => $context->eligibility === [] ? null : $context->eligibility,
            'payment' => $context->payment === [] ? null : array_map(static fn (PaymentContext $payment): array => self::compact(['handler' => $payment->handler, 'types' => $payment->types === [] ? null : $payment->types]), $context->payment),
        ]));
    }

    /**
     * @return array<string, mixed>|JsonObject
     */
    public function encodeSignals(Signals $signals): array|JsonObject
    {
        return self::objectOrEmpty($signals->values);
    }

    /**
     * @return array<string, mixed>|JsonObject
     */
    public function encodeAttribution(Attribution $attribution): array|JsonObject
    {
        return self::objectOrEmpty($attribution->values);
    }

    /**
     * @return array<string, mixed>
     */
    public function encodePolicy(Policy $policy): array
    {
        return $policy->extensions + self::compact([
            'type' => $policy->type,
            'description' => $this->encodeDescription($policy->description),
            'applies_to' => $policy->appliesTo === [] ? null : $policy->appliesTo,
            'url' => $policy->url,
        ]);
    }

    /**
     * @return array<string, mixed>|JsonObject
     */
    public function encodeActions(Actions $actions): array|JsonObject
    {
        $encoded = [];

        foreach ($actions->byKey as $key => $instances) {
            $encoded[$key] = array_map(static fn (ActionInstance $instance): array => $instance->config === [] ? ['id' => $instance->id] : ['id' => $instance->id, 'config' => $instance->config], $instances);
        }

        return self::objectOrEmpty($encoded);
    }

    /**
     * The discount extension's `discounts` object, the same on a cart and a checkout
     * (`shopping/discount.json`, `$defs/discounts_object`).
     *
     * @return array<string, mixed>|JsonObject
     */
    public function encodeDiscounts(Discounts $discounts): array|JsonObject
    {
        $encoded = array_filter([
            'codes' => $discounts->codes === [] ? null : $discounts->codes,
            'applied' => $discounts->applied === [] ? null : array_map($this->encodeAppliedDiscount(...), $discounts->applied),
        ], static fn (mixed $value): bool => $value !== null);

        return self::objectOrEmpty($encoded);
    }

    /**
     * @return array<string, mixed>
     */
    public function encodeAppliedDiscount(AppliedDiscount $discount): array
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

    /**
     * @param array<array-key, mixed> $data
     */
    public function decodeLineItem(array $data, string $path): LineItem
    {
        $item = WireInput::object($data['item'] ?? null, $path . '/item');
        $quantityUnit = WireInput::optionalObject($item, 'quantity_unit', $path . '/item');

        return new LineItem(
            WireInput::optionalString($data, 'id', $path),
            new Item(
                WireInput::requiredString($item, 'id', $path . '/item'),
                quantityUnit: $quantityUnit !== null && $this->carriesStructuredUnits() ? $this->decodeQuantityUnit($quantityUnit, $path . '/item/quantity_unit') : null,
            ),
            WireInput::requiredInt($data, 'quantity', $path),
            parentId: WireInput::optionalString($data, 'parent_id', $path),
        );
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public function decodeQuantityUnit(array $data, string $path): QuantityUnit
    {
        return new QuantityUnit($this->decodeUnit($data, $path), WireInput::optionalInt($data, 'increment', $path) ?? 1);
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public function decodeBuyer(array $data, string $path): Buyer
    {
        return new Buyer(
            WireInput::optionalString($data, 'first_name', $path),
            WireInput::optionalString($data, 'last_name', $path),
            WireInput::optionalString($data, 'email', $path),
            WireInput::optionalString($data, 'phone_number', $path),
            WireInput::remainder($data, ['first_name', 'last_name', 'email', 'phone_number']),
        );
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public function decodeContext(array $data, string $path): Context
    {
        $known = ['address_country', 'address_region', 'postal_code', 'intent', 'language', 'currency', 'eligibility', 'payment'];

        if ($this->carriesContextLocation()) {
            $known[] = 'location';
        }

        $payment = [];

        foreach (WireInput::optionalList($data, 'payment', $path) as $index => $row) {
            $row = WireInput::object($row, $path . '/payment/' . $index);
            $payment[] = new PaymentContext(WireInput::requiredString($row, 'handler', $path . '/payment/' . $index), WireInput::stringList($row, 'types', $path . '/payment/' . $index));
        }

        return new Context(
            WireInput::optionalString($data, 'address_country', $path),
            WireInput::optionalString($data, 'address_region', $path),
            WireInput::optionalString($data, 'postal_code', $path),
            $this->carriesContextLocation() ? WireInput::optionalString($data, 'location', $path) : null,
            WireInput::optionalString($data, 'intent', $path),
            WireInput::optionalString($data, 'language', $path),
            WireInput::optionalString($data, 'currency', $path),
            WireInput::stringList($data, 'eligibility', $path),
            $payment,
            WireInput::remainder($data, $known),
        );
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public function decodeSignals(array $data): Signals
    {
        return new Signals(WireInput::remainder($data, []));
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public function decodeAttribution(array $data, string $path): Attribution
    {
        $values = [];

        foreach (array_keys($data) as $key) {
            $values[(string) $key] = WireInput::requiredString($data, (string) $key, $path);
        }

        return new Attribution($values);
    }

    /**
     * @param array<array-key, mixed> $data
     */
    protected function decodeUnit(array $data, string $path): Unit
    {
        return new Unit(WireInput::requiredString($data, 'unit', $path), WireInput::requiredString($data, 'display_text', $path), WireInput::optionalInt($data, 'scale', $path) ?? 0);
    }

    /**
     * @return array<string, mixed>
     */
    public function encodeMeasure(Measure $measure): array
    {
        return $this->encodeUnit($measure->unit) + ['value' => $measure->value];
    }

    /**
     * @param array<string, mixed> $members
     *
     * @return array<string, mixed>
     */
    protected static function compact(array $members): array
    {
        return array_filter($members, static fn (mixed $value): bool => $value !== null);
    }

    /**
     * An object that is empty must still serialise as `{}`, not as `[]`.
     *
     * @param array<string, mixed> $members
     *
     * @return array<string, mixed>|JsonObject
     */
    protected static function objectOrEmpty(array $members): array|JsonObject
    {
        return $members === [] ? JsonObject::empty() : $members;
    }
}
