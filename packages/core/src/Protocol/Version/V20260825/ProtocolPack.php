<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol\Version\V20260825;

use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Protocol\CompositeWireDecoder;
use Ucp\Sdk\Protocol\CompositeWireEncoder;
use Ucp\Sdk\Protocol\Version\AbstractProtocolPack;

/**
 * Complete UCP 2026-08-25 protocol pack: spec metadata, profile codec, composite wire codecs,
 * capability name mapping, and pinned Draft 2020-12 schema references.
 */
final class ProtocolPack extends AbstractProtocolPack
{
    private const REQUEST_SCHEMAS = [
        'search_catalog' => 'shopping/catalog_search.json#/$defs/search_request',
        'lookup_catalog' => 'shopping/catalog_lookup.json#/$defs/lookup_request',
        'get_product' => 'shopping/catalog_lookup.json#/$defs/get_product_request',
        'create_cart' => 'shopping/cart.json',
        'update_cart' => 'shopping/cart.json',
        'create_checkout' => 'shopping/checkout.json',
        'update_checkout' => 'shopping/checkout.json',
        'complete_checkout' => 'shopping/checkout.json',
        'search_locations' => 'common/location_search.json#/$defs/search_request',
        'lookup_locations' => 'common/location_lookup.json#/$defs/lookup_request',
        'ask_business' => 'common/ask.json#/$defs/ask_request',
    ];

    private const RESPONSE_SCHEMAS = [
        'search_catalog' => 'shopping/catalog_search.json#/$defs/search_response',
        'lookup_catalog' => 'shopping/catalog_lookup.json#/$defs/lookup_response',
        'get_product' => 'shopping/catalog_lookup.json#/$defs/get_product_response',
        'create_cart' => 'shopping/cart.json',
        'get_cart' => 'shopping/cart.json',
        'update_cart' => 'shopping/cart.json',
        'cancel_cart' => 'shopping/cart.json',
        'create_checkout' => 'shopping/checkout.json',
        'get_checkout' => 'shopping/checkout.json',
        'update_checkout' => 'shopping/checkout.json',
        'complete_checkout' => 'shopping/checkout.json',
        'cancel_checkout' => 'shopping/checkout.json',
        'get_order' => 'shopping/order.json',
        'search_locations' => 'common/location_search.json#/$defs/search_response',
        'lookup_locations' => 'common/location_lookup.json#/$defs/lookup_response',
        'ask_business' => 'common/ask.json#/$defs/ask_response',
    ];

    public function __construct(?string $schemaRoot = null)
    {
        $common = new CommonCodec();
        $catalog = new CatalogCodec($common);
        $cart = new CartCodec($common);
        $checkout = new CheckoutCodec();
        $order = new OrderCodec();
        $location = new LocationCodec($common);
        $ask = new AskCodec($common);

        parent::__construct(
            SpecMetadata::create(),
            new ProfileCodec(),
            new CompositeWireDecoder([$catalog, $cart, $checkout, $location, $ask]),
            new CompositeWireEncoder([$catalog, $cart, $checkout, $order, $location, $ask]),
            $schemaRoot ?? \dirname(__DIR__, 4) . '/resources/schema/pinned/2026-08-25',
        );
    }

    public function version(): UcpProtocolVersion
    {
        return UcpProtocolVersion::V20260825;
    }

    protected function requestSchemas(): array
    {
        return self::REQUEST_SCHEMAS;
    }

    protected function responseSchemas(): array
    {
        return self::RESPONSE_SCHEMAS;
    }
}
