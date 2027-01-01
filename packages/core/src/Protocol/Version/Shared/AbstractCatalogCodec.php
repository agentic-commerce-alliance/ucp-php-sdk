<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol\Version\Shared;

use Ucp\Sdk\Domain\Catalog\Barcode;
use Ucp\Sdk\Domain\Catalog\CatalogLookupQuery;
use Ucp\Sdk\Domain\Catalog\CatalogLookupResult;
use Ucp\Sdk\Domain\Catalog\CatalogSearchQuery;
use Ucp\Sdk\Domain\Catalog\CatalogSearchResult;
use Ucp\Sdk\Domain\Catalog\Category;
use Ucp\Sdk\Domain\Catalog\PaginationRequest;
use Ucp\Sdk\Domain\Catalog\PaginationResponse;
use Ucp\Sdk\Domain\Catalog\PriceFilter;
use Ucp\Sdk\Domain\Catalog\PriceRange;
use Ucp\Sdk\Domain\Catalog\Product;
use Ucp\Sdk\Domain\Catalog\ProductDetail;
use Ucp\Sdk\Domain\Catalog\ProductOption;
use Ucp\Sdk\Domain\Catalog\ProductQuery;
use Ucp\Sdk\Domain\Catalog\ProductVariant;
use Ucp\Sdk\Domain\Catalog\Rating;
use Ucp\Sdk\Domain\Catalog\SearchFilters;
use Ucp\Sdk\Domain\Catalog\SelectedOption;
use Ucp\Sdk\Domain\Common\Actions;
use Ucp\Sdk\Domain\Common\Attribution;
use Ucp\Sdk\Domain\Common\Context;
use Ucp\Sdk\Domain\Common\JsonObject;
use Ucp\Sdk\Domain\Common\Message;
use Ucp\Sdk\Domain\Common\Policy;
use Ucp\Sdk\Domain\Common\Signals;
use Ucp\Sdk\Kernel\Operation\OperationDefinition;
use Ucp\Sdk\Module\CatalogModule;
use Ucp\Sdk\Protocol\WireDecoderInterface;
use Ucp\Sdk\Protocol\WireEncoderInterface;

/**
 * Wire mapping of the catalog operations (`search_catalog`, `lookup_catalog`, `get_product`).
 * The two protocol versions differ only through the common codec's hooks, so one body serves
 * both and each version's class just supplies its common codec.
 */
abstract class AbstractCatalogCodec implements WireEncoderInterface, WireDecoderInterface
{
    public function __construct(
        private readonly AbstractCommonCodec $common,
    ) {
    }

    public function supports(OperationDefinition $operation): bool
    {
        return in_array($operation->name, CatalogModule::OPERATIONS, true);
    }

    public function decode(OperationDefinition $operation, array $payload): object
    {
        return match ($operation->name) {
            CatalogModule::SEARCH => $this->decodeSearch($payload),
            CatalogModule::LOOKUP => $this->decodeLookup($payload),
            CatalogModule::GET_PRODUCT => $this->decodeProduct($payload),
            default => throw new \LogicException(sprintf('The catalog codec does not decode "%s".', $operation->name)),
        };
    }

    public function encode(OperationDefinition $operation, object $result): array
    {
        return match (true) {
            $result instanceof CatalogSearchResult => $this->encodeSearch($result),
            $result instanceof CatalogLookupResult => $this->encodeLookup($result),
            $result instanceof ProductDetail => $this->encodeProductDetail($result),
            default => throw new \LogicException(sprintf('The catalog codec cannot encode %s for "%s".', $result::class, $operation->name)),
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function encodeProduct(Product $product): array
    {
        return self::compact([
            'id' => $product->id,
            'handle' => $product->handle,
            'title' => $product->title,
            'description' => $this->common->encodeDescription($product->description),
            'url' => $product->url,
            'categories' => self::nonEmpty(array_map($this->encodeCategory(...), $product->categories)),
            'price_range' => $this->encodePriceRange($product->priceRange),
            'list_price_range' => $product->listPriceRange === null ? null : $this->encodePriceRange($product->listPriceRange),
            'media' => self::nonEmpty(array_map($this->common->encodeMedia(...), $product->media)),
            'options' => self::nonEmpty(array_map($this->encodeOption(...), $product->options)),
            'variants' => array_map($this->encodeVariant(...), $product->variants),
            'rating' => $product->rating === null ? null : $this->encodeRating($product->rating),
            'tags' => self::nonEmpty($product->tags),
            'metadata' => self::metadata($product->metadata),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function encodeVariant(ProductVariant $variant): array
    {
        return self::compact([
            'id' => $variant->id,
            'sku' => $variant->sku,
            'barcodes' => self::nonEmpty(array_map(static fn (Barcode $barcode): array => ['type' => $barcode->type, 'value' => $barcode->value], $variant->barcodes)),
            'handle' => $variant->handle,
            'title' => $variant->title,
            'description' => $this->common->encodeDescription($variant->description),
            'url' => $variant->url,
            'categories' => self::nonEmpty(array_map($this->encodeCategory(...), $variant->categories)),
            'price' => $this->common->encodeMoney($variant->price),
            'quantity_unit' => $variant->quantityUnit !== null && $this->common->carriesStructuredUnits() ? $this->common->encodeQuantityUnit($variant->quantityUnit) : null,
            'list_price' => $variant->listPrice === null ? null : $this->common->encodeMoney($variant->listPrice),
            'unit_price' => $variant->unitPrice === null ? null : $this->common->encodeUnitPrice($variant->unitPrice),
            'availability' => $variant->availability === null ? null : self::compact(['available' => $variant->availability->available, 'status' => $variant->availability->status]),
            'condition' => self::nonEmpty($variant->condition),
            'options' => self::nonEmpty(array_map($this->encodeSelectedOption(...), $variant->options)),
            'media' => self::nonEmpty(array_map($this->common->encodeMedia(...), $variant->media)),
            'rating' => $variant->rating === null ? null : $this->encodeRating($variant->rating),
            'tags' => self::nonEmpty($variant->tags),
            'metadata' => self::metadata($variant->metadata),
            'seller' => $variant->seller === null ? null : self::compact(['name' => $variant->seller->name, 'links' => self::nonEmpty(array_map($this->common->encodeLink(...), $variant->seller->links))]),
            'inputs' => self::nonEmpty(array_map(static fn ($input): array => self::compact(['id' => $input->id, 'match' => $input->match]), $variant->inputs)),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function encodeSearch(CatalogSearchResult $result): array
    {
        return self::compact([
            'products' => array_map($this->encodeProduct(...), $result->products),
            'pagination' => $result->pagination === null ? null : $this->encodePagination($result->pagination),
        ] + $this->responseExtras($result->messages, $result->policies, $result->actions));
    }

    /**
     * @return array<string, mixed>
     */
    private function encodeLookup(CatalogLookupResult $result): array
    {
        return self::compact(['products' => array_map($this->encodeProduct(...), $result->products)] + $this->responseExtras($result->messages, $result->policies, $result->actions));
    }

    /**
     * The product's own option axes are replaced by the detail options when the detail has any,
     * since a detail option value is an option value plus its availability signals.
     *
     * @return array<string, mixed>
     */
    private function encodeProductDetail(ProductDetail $detail): array
    {
        $product = $this->encodeProduct($detail->product);

        if ($detail->selected !== []) {
            $product['selected'] = array_map($this->encodeSelectedOption(...), $detail->selected);
        }

        if ($detail->options !== []) {
            $product['options'] = array_map(fn ($option): array => [
                'name' => $option->name,
                'values' => array_map(static fn ($value): array => self::compact([
                    'id' => $value->value->id,
                    'label' => $value->value->label,
                    'available' => $value->available,
                    'exists' => $value->exists,
                ]), $option->values),
            ], $detail->options);
        }

        return ['product' => $product] + self::compact($this->responseExtras($detail->messages, $detail->policies, $detail->actions));
    }

    /**
     * @param list<Message> $messages
     * @param list<Policy>  $policies
     *
     * @return array<string, mixed>
     */
    private function responseExtras(array $messages, array $policies, ?Actions $actions): array
    {
        $extras = ['messages' => self::nonEmpty(array_map($this->common->encodeMessage(...), $messages))];

        if ($this->common->carriesActionsAndPolicies()) {
            $extras['policies'] = self::nonEmpty(array_map($this->common->encodePolicy(...), $policies));
            $extras['actions'] = $actions === null || $actions->isEmpty() ? null : $this->common->encodeActions($actions);
        }

        return $extras;
    }

    /**
     * @return array<string, mixed>
     */
    private function encodePagination(PaginationResponse $pagination): array
    {
        return self::compact(['cursor' => $pagination->cursor, 'has_next_page' => $pagination->hasNextPage, 'total_count' => $pagination->totalCount]);
    }

    /**
     * @return array<string, mixed>
     */
    private function encodePriceRange(PriceRange $range): array
    {
        return ['min' => $this->common->encodeMoney($range->min), 'max' => $this->common->encodeMoney($range->max)];
    }

    /**
     * @return array<string, mixed>
     */
    private function encodeCategory(Category $category): array
    {
        return self::compact(['value' => $category->value, 'taxonomy' => $category->taxonomy]);
    }

    /**
     * @return array<string, mixed>
     */
    private function encodeOption(ProductOption $option): array
    {
        return [
            'name' => $option->name,
            'values' => array_map(static fn ($value): array => self::compact(['id' => $value->id, 'label' => $value->label]), $option->values),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function encodeSelectedOption(SelectedOption $option): array
    {
        return self::compact(['name' => $option->name, 'id' => $option->id, 'label' => $option->label]);
    }

    /**
     * @return array<string, mixed>
     */
    private function encodeRating(Rating $rating): array
    {
        return self::compact(['value' => $rating->value, 'scale_min' => $rating->scaleMin, 'scale_max' => $rating->scaleMax, 'count' => $rating->count]);
    }

    /**
     * @param array<array-key, mixed> $payload
     */
    private function decodeSearch(array $payload): CatalogSearchQuery
    {
        $pagination = WireInput::optionalObject($payload, 'pagination', '');

        return new CatalogSearchQuery(
            WireInput::optionalString($payload, 'query', ''),
            $this->decodeFilters($payload),
            $pagination === null ? null : new PaginationRequest(WireInput::optionalString($pagination, 'cursor', '/pagination'), WireInput::optionalInt($pagination, 'limit', '/pagination')),
            ...$this->decodeHints($payload),
        );
    }

    /**
     * @param array<array-key, mixed> $payload
     */
    private function decodeLookup(array $payload): CatalogLookupQuery
    {
        return new CatalogLookupQuery(WireInput::stringList($payload, 'ids', ''), $this->decodeFilters($payload), ...$this->decodeHints($payload));
    }

    /**
     * @param array<array-key, mixed> $payload
     */
    private function decodeProduct(array $payload): ProductQuery
    {
        $selected = [];

        foreach (WireInput::optionalList($payload, 'selected', '') as $index => $row) {
            $row = WireInput::object($row, '/selected/' . $index);
            $selected[] = new SelectedOption(
                WireInput::requiredString($row, 'name', '/selected/' . $index),
                WireInput::requiredString($row, 'label', '/selected/' . $index),
                WireInput::optionalString($row, 'id', '/selected/' . $index),
            );
        }

        return new ProductQuery(
            WireInput::requiredString($payload, 'id', ''),
            $selected,
            WireInput::stringList($payload, 'preferences', ''),
            $this->decodeFilters($payload),
            ...$this->decodeHints($payload),
        );
    }

    /**
     * @param array<array-key, mixed> $payload
     */
    private function decodeFilters(array $payload): ?SearchFilters
    {
        $filters = WireInput::optionalObject($payload, 'filters', '');

        if ($filters === null) {
            return null;
        }

        $price = WireInput::optionalObject($filters, 'price', '/filters');
        $condition = self::conditionLabels($filters['condition'] ?? null);

        return new SearchFilters(
            WireInput::stringList($filters, 'categories', '/filters'),
            $price === null ? null : new PriceFilter(WireInput::optionalInt($price, 'min', '/filters/price'), WireInput::optionalInt($price, 'max', '/filters/price')),
            WireInput::remainder($filters, $condition === [] ? ['categories', 'price'] : ['categories', 'price', 'condition']),
            $condition,
        );
    }

    /**
     * Both released versions leave a `condition` filter open, so one of another shape is a business's
     * own filter and no error.
     *
     * @return list<string>
     */
    private static function conditionLabels(mixed $condition): array
    {
        if (!is_array($condition) || !array_is_list($condition)) {
            return [];
        }

        $labels = array_values(array_filter($condition, static fn (mixed $label): bool => is_string($label) && $label !== ''));

        return count($labels) === count($condition) ? $labels : [];
    }

    /**
     * The context, signals and attribution members every catalog request may carry, as the named
     * arguments the query constructors share.
     *
     * @param array<array-key, mixed> $payload
     *
     * @return array{context: ?Context, signals: ?Signals, attribution: ?Attribution}
     */
    private function decodeHints(array $payload): array
    {
        $context = WireInput::optionalObject($payload, 'context', '');
        $signals = WireInput::optionalObject($payload, 'signals', '');
        $attribution = WireInput::optionalObject($payload, 'attribution', '');

        return [
            'context' => $context === null ? null : $this->common->decodeContext($context, '/context'),
            'signals' => $signals === null ? null : $this->common->decodeSignals($signals),
            'attribution' => $attribution === null ? null : $this->common->decodeAttribution($attribution, '/attribution'),
        ];
    }

    /**
     * @param array<string, mixed> $members
     *
     * @return array<string, mixed>
     */
    private static function compact(array $members): array
    {
        return array_filter($members, static fn (mixed $value): bool => $value !== null);
    }

    /**
     * @param array<array-key, mixed> $items
     *
     * @return array<array-key, mixed>|null
     */
    private static function nonEmpty(array $items): ?array
    {
        return $items === [] ? null : $items;
    }

    /**
     * @param array<string, mixed> $metadata
     */
    private static function metadata(array $metadata): ?JsonObject
    {
        return $metadata === [] ? null : new JsonObject($metadata);
    }
}
