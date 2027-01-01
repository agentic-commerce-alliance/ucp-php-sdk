<?php

declare(strict_types=1);

namespace Ucp\Sdk\Module;

use Ucp\Sdk\Domain\Catalog\CatalogLookupQuery;
use Ucp\Sdk\Domain\Catalog\CatalogSearchQuery;
use Ucp\Sdk\Domain\Catalog\ProductQuery;
use Ucp\Sdk\Enum\UcpCapability;
use Ucp\Sdk\Kernel\Operation\CapabilityModuleInterface;
use Ucp\Sdk\Kernel\Operation\OperationCall;
use Ucp\Sdk\Kernel\Operation\OperationDefinition;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Provider\CatalogProviderInterface;

/**
 * The catalog capabilities: `search_catalog` for free-text discovery, `lookup_catalog` for
 * fetching known ids and `get_product` for one product with option availability. The spec puts
 * `get_product` in the lookup schema file, so it belongs to the lookup capability.
 *
 * Every operation is a POST: the spec has no catalog GET. A platform integration supplies a
 * `CatalogProviderInterface`; nothing here touches commerce data.
 */
final class CatalogModule implements CapabilityModuleInterface
{
    public const SEARCH = 'search_catalog';

    public const LOOKUP = 'lookup_catalog';

    public const GET_PRODUCT = 'get_product';

    public const OPERATIONS = [self::SEARCH, self::LOOKUP, self::GET_PRODUCT];

    private const OBJECT = ['type' => 'object'];

    public function __construct(
        private readonly CatalogProviderInterface $provider,
    ) {
    }

    public function capabilities(): array
    {
        return [UcpCapability::CatalogSearch->value, UcpCapability::CatalogLookup->value];
    }

    public function operations(): array
    {
        $hints = ['context' => self::OBJECT, 'signals' => self::OBJECT, 'attribution' => self::OBJECT];

        return [
            new OperationDefinition(
                self::SEARCH,
                UcpCapability::CatalogSearch->value,
                'POST',
                '/catalog/search',
                requestSchema: 'search_catalog.request',
                responseSchema: 'search_catalog.response',
                description: 'Search the catalog with free text, filters and cursor pagination.',
                payloadSchema: ['type' => 'object', 'properties' => [
                    'query' => ['type' => 'string'],
                    'filters' => self::OBJECT,
                    'pagination' => ['type' => 'object', 'properties' => ['cursor' => ['type' => 'string'], 'limit' => ['type' => 'integer', 'minimum' => 1]]],
                ] + $hints],
                toolArgument: 'catalog',
            ),
            new OperationDefinition(
                self::LOOKUP,
                UcpCapability::CatalogLookup->value,
                'POST',
                '/catalog/lookup',
                requestSchema: 'lookup_catalog.request',
                responseSchema: 'lookup_catalog.response',
                description: 'Fetch products or variants by id. Each returned variant says which id it answers.',
                payloadSchema: ['type' => 'object', 'required' => ['ids'], 'properties' => [
                    'ids' => ['type' => 'array', 'minItems' => 1, 'items' => ['type' => 'string']],
                    'filters' => self::OBJECT,
                ] + $hints],
                toolArgument: 'catalog',
            ),
            new OperationDefinition(
                self::GET_PRODUCT,
                UcpCapability::CatalogLookup->value,
                'POST',
                '/catalog/product',
                requestSchema: 'get_product.request',
                responseSchema: 'get_product.response',
                description: 'Fetch one product with option availability for the options already selected.',
                payloadSchema: ['type' => 'object', 'required' => ['id'], 'properties' => [
                    'id' => ['type' => 'string'],
                    'selected' => ['type' => 'array', 'items' => ['type' => 'object', 'required' => ['name', 'label'], 'properties' => ['name' => ['type' => 'string'], 'label' => ['type' => 'string'], 'id' => ['type' => 'string']]]],
                    'preferences' => ['type' => 'array', 'items' => ['type' => 'string']],
                    'filters' => self::OBJECT,
                ] + $hints],
                toolArgument: 'catalog',
            ),
        ];
    }

    public function execute(OperationCall $call, object|array $command, RequestContext $context): object
    {
        return match (true) {
            $command instanceof CatalogSearchQuery => $this->provider->search($command, $context),
            $command instanceof CatalogLookupQuery => $this->provider->lookup($command, $context),
            $command instanceof ProductQuery => $this->provider->product($command, $context),
            default => throw new \LogicException(sprintf('Operation "%s" needs a decoded catalog query, got %s.', $call->operation, get_debug_type($command))),
        };
    }
}
