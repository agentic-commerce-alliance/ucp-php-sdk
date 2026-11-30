<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol\Version\V20260408;

use Ucp\Sdk\Enum\UcpCapability;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Protocol\CompositeWireDecoder;
use Ucp\Sdk\Protocol\CompositeWireEncoder;
use Ucp\Sdk\Protocol\Version\AbstractProtocolPack;

/**
 * Complete UCP 2026-04-08 (N-1) protocol pack: spec metadata, profile codec, composite wire
 * codecs, legacy AP2 capability spelling, and pinned Draft 2020-12 schema references.
 */
final readonly class ProtocolPack extends AbstractProtocolPack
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
    ];

    public function __construct(?string $schemaRoot = null)
    {
        $common = new CommonCodec();
        $catalog = new CatalogCodec($common);
        $cart = new CartCodec($common);
        $checkout = new CheckoutCodec();
        $order = new OrderCodec();

        parent::__construct(
            SpecMetadata::create(),
            new ProfileCodec(),
            new CompositeWireDecoder([$catalog, $cart, $checkout]),
            new CompositeWireEncoder([$catalog, $cart, $checkout, $order]),
            $schemaRoot ?? \dirname(__DIR__, 4) . '/resources/schema/pinned/2026-04-08',
        );
    }

    public function version(): UcpProtocolVersion
    {
        return UcpProtocolVersion::V20260408;
    }

    public function mapCapabilityName(UcpCapability $capability): string
    {
        if ($capability === UcpCapability::PaymentAp2Mandate) {
            return UcpCapability::Ap2MandateLegacy->value;
        }

        return parent::mapCapabilityName($capability);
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
