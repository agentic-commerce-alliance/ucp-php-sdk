<?php

declare(strict_types=1);

namespace Ucp\Example\Bootstrap;

use Ucp\Sdk\Domain\Catalog\CatalogLookupQuery;
use Ucp\Sdk\Domain\Catalog\CatalogLookupResult;
use Ucp\Sdk\Domain\Catalog\CatalogSearchQuery;
use Ucp\Sdk\Domain\Catalog\CatalogSearchResult;
use Ucp\Sdk\Domain\Catalog\InputCorrelation;
use Ucp\Sdk\Domain\Catalog\Product;
use Ucp\Sdk\Domain\Catalog\ProductDetail;
use Ucp\Sdk\Domain\Catalog\ProductQuery;
use Ucp\Sdk\Domain\Catalog\ProductVariant;
use Ucp\Sdk\Domain\Common\Description;
use Ucp\Sdk\Domain\Common\Money;
use Ucp\Sdk\Error\ResourceNotFoundException;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Provider\CatalogProviderInterface;

final readonly class MinimalCatalogProvider implements CatalogProviderInterface
{
    public function search(CatalogSearchQuery $query, RequestContext $context): CatalogSearchResult
    {
        return new CatalogSearchResult([$this->demoProduct()]);
    }

    public function lookup(CatalogLookupQuery $query, RequestContext $context): CatalogLookupResult
    {
        $products = [];

        foreach ($query->ids as $id) {
            if ($id === 'prod-hello' || $id === 'sku-hello') {
                $products[] = $this->demoProduct([new InputCorrelation($id, 'exact')]);
                break;
            }
        }

        return new CatalogLookupResult($products);
    }

    public function product(ProductQuery $query, RequestContext $context): ProductDetail
    {
        if ($query->id !== 'prod-hello' && $query->id !== 'sku-hello') {
            throw ResourceNotFoundException::forResource('product', $query->id);
        }

        return new ProductDetail($this->demoProduct());
    }

    /**
     * @param list<InputCorrelation> $inputs
     */
    private function demoProduct(array $inputs = []): Product
    {
        $description = new Description('Minimal hello-world UCP product.');

        return new Product('prod-hello', 'Hello UCP Mug', $description, [
            new ProductVariant('sku-hello', 'Hello UCP Mug', $description, new Money(1995, 'USD'), sku: 'HELLO-MUG', inputs: $inputs),
        ]);
    }
}
