<?php

declare(strict_types=1);

namespace Ucp\Example\Merchant\Provider;

use Ucp\Example\Merchant\Catalog\DemoCatalogFixture;
use Ucp\Sdk\Domain\Catalog\CatalogLookupQuery;
use Ucp\Sdk\Domain\Catalog\CatalogLookupResult;
use Ucp\Sdk\Domain\Catalog\CatalogSearchQuery;
use Ucp\Sdk\Domain\Catalog\CatalogSearchResult;
use Ucp\Sdk\Domain\Catalog\DetailOptionValue;
use Ucp\Sdk\Domain\Catalog\DetailProductOption;
use Ucp\Sdk\Domain\Catalog\InputCorrelation;
use Ucp\Sdk\Domain\Catalog\PaginationResponse;
use Ucp\Sdk\Domain\Catalog\Product;
use Ucp\Sdk\Domain\Catalog\ProductDetail;
use Ucp\Sdk\Domain\Catalog\ProductQuery;
use Ucp\Sdk\Domain\Catalog\SelectedOption;
use Ucp\Sdk\Error\ResourceNotFoundException;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Provider\CatalogProviderInterface;

final class DemoCatalogProvider implements CatalogProviderInterface
{
    public function __construct(
        private readonly DemoCatalogFixture $fixture,
    ) {
    }

    public function search(CatalogSearchQuery $query, RequestContext $context): CatalogSearchResult
    {
        $baseUri = $context->config->protocol->baseUri;
        $needle = $query->query !== null ? strtolower(trim($query->query)) : '';
        $matched = [];

        foreach ($this->fixture->products($baseUri) as $product) {
            if ($needle !== '' && ! $this->matchesText($product, $needle)) {
                continue;
            }

            if ($query->filters !== null && ! $this->matchesFilters($product, $query)) {
                continue;
            }

            $matched[] = $product;
        }

        $limit = $query->pagination !== null ? $query->pagination->limit : 20;
        $slice = array_slice($matched, 0, max(1, $limit));

        return new CatalogSearchResult(
            $slice,
            new PaginationResponse(count($matched) > count($slice), null, count($matched)),
            [],
            $this->fixture->defaultPolicies($baseUri),
        );
    }

    public function lookup(CatalogLookupQuery $query, RequestContext $context): CatalogLookupResult
    {
        $baseUri = $context->config->protocol->baseUri;
        $all = $this->fixture->products($baseUri);
        $byProductId = [];

        foreach ($query->ids as $lookupId) {
            foreach ($all as $product) {
                if ($this->matchesLookupId($product, $lookupId)) {
                    $byProductId[$product->id]['product'] = $product;
                    $byProductId[$product->id]['inputs'][] = new InputCorrelation($lookupId, 'exact');
                }
            }
        }

        $results = [];

        foreach ($byProductId as $entry) {
            $results[] = $this->fixture->withInputs($entry['product'], $entry['inputs']);
        }

        return new CatalogLookupResult($results, [], $this->fixture->defaultPolicies($baseUri));
    }

    public function product(ProductQuery $query, RequestContext $context): ProductDetail
    {
        $baseUri = $context->config->protocol->baseUri;

        foreach ($this->fixture->products($baseUri) as $product) {
            if ($this->matchesLookupId($product, $query->id)) {
                $detailOptions = [];
                $selected = $query->selected;

                foreach ($product->options as $option) {
                    $values = array_map(
                        static fn ($value): DetailOptionValue => new DetailOptionValue($value, true, true),
                        $option->values,
                    );
                    $detailOptions[] = new DetailProductOption($option->name, $values);

                    if ($selected === []) {
                        $first = $option->values[0];
                        $selected[] = new SelectedOption($option->name, $first->label, $first->id);
                    }
                }

                return new ProductDetail(
                    $product,
                    $selected,
                    $detailOptions,
                    [],
                    $this->fixture->defaultPolicies($baseUri),
                );
            }
        }

        throw ResourceNotFoundException::forResource('product', $query->id);
    }

    private function matchesText(Product $product, string $needle): bool
    {
        $haystack = strtolower(implode(' ', [
            $product->id,
            $product->title,
            $product->description->plain,
            implode(' ', $product->tags),
        ]));

        return str_contains($haystack, $needle);
    }

    private function matchesFilters(Product $product, CatalogSearchQuery $query): bool
    {
        $filters = $query->filters;

        if ($filters === null) {
            return true;
        }

        if ($filters->price !== null) {
            if ($filters->price->min !== null && $product->priceRange->max->amount < $filters->price->min) {
                return false;
            }

            if ($filters->price->max !== null && $product->priceRange->min->amount > $filters->price->max) {
                return false;
            }
        }

        if ($filters->categories !== []) {
            $matchedCategory = false;

            foreach ($product->categories as $category) {
                if (in_array($category->value, $filters->categories, true)) {
                    $matchedCategory = true;
                    break;
                }
            }

            if (! $matchedCategory) {
                return false;
            }
        }

        return true;
    }

    private function matchesLookupId(Product $product, string $id): bool
    {
        if ($product->id === $id || $product->handle === $id) {
            return true;
        }

        foreach ($product->variants as $variant) {
            if ($variant->id === $id || $variant->sku === $id || $variant->handle === $id) {
                return true;
            }
        }

        return false;
    }
}
