<?php

declare(strict_types=1);

namespace Ucp\Sdk\Internal\Profile;

use Ucp\Sdk\Enum\UcpProtocolVersion;

/**
 * What a business profile has to say about a well-known capability: where its spec page and its
 * schema live, and which capabilities it extends.
 *
 * `extends` is read off the pinned schemas: an extension schema declares one `$defs` entry per
 * parent capability it composes into (for example `shopping/discount.json` has `dev.ucp.shopping.cart`
 * and `dev.ucp.shopping.checkout`). The spec URLs are the `spec` values the upstream documentation
 * publishes for each capability.
 */
final class CapabilityCatalog
{
    private const SHOPPING_PARENTS = ['dev.ucp.shopping.cart', 'dev.ucp.shopping.checkout'];

    /** @var array<string, list<string>> */
    private const EXTENDS_20260825 = [
        'dev.ucp.shopping.discount' => self::SHOPPING_PARENTS,
        'dev.ucp.shopping.buyer_consent' => self::SHOPPING_PARENTS,
        // Checkout only: catalog is added by `ProtocolConfig::$fulfillmentOnCatalog`, see FULFILLMENT_CATALOG_PARENTS.
        'dev.ucp.shopping.fulfillment' => ['dev.ucp.shopping.checkout'],
        'dev.ucp.common.loyalty' => ['dev.ucp.shopping.catalog.search', 'dev.ucp.shopping.catalog.lookup', 'dev.ucp.shopping.cart', 'dev.ucp.shopping.checkout'],
        'dev.ucp.common.payment.ap2_mandate' => ['dev.ucp.shopping.checkout'],
        'dev.ucp.common.payment.authentication' => ['dev.ucp.shopping.checkout'],
        'dev.ucp.common.payment.split_payments' => ['dev.ucp.shopping.checkout'],
        'dev.ucp.common.payment.terms' => ['dev.ucp.shopping.checkout', 'dev.ucp.shopping.order'],
    ];

    /**
     * The catalog parents `shopping/fulfillment.json` defines from 2026-08-25 on. The spec lets a
     * business list them to expose fulfillment on catalog or omit them to stay checkout-only, so they
     * are published only when the host says its catalog responses carry fulfillment.
     */
    private const FULFILLMENT_CATALOG_PARENTS = ['dev.ucp.shopping.catalog.search', 'dev.ucp.shopping.catalog.lookup'];

    /** @var array<string, list<string>> */
    private const EXTENDS_20260408 = [
        'dev.ucp.shopping.discount' => self::SHOPPING_PARENTS,
        'dev.ucp.shopping.buyer_consent' => ['dev.ucp.shopping.checkout'],
        'dev.ucp.shopping.fulfillment' => ['dev.ucp.shopping.checkout'],
        'dev.ucp.common.loyalty' => ['dev.ucp.shopping.catalog.search', 'dev.ucp.shopping.catalog.lookup', 'dev.ucp.shopping.cart', 'dev.ucp.shopping.checkout'],
        'dev.ucp.shopping.ap2_mandate' => ['dev.ucp.shopping.checkout'],
    ];

    /** @var array<string, string> */
    private const SPEC_PAGES_20260825 = [
        'dev.ucp.shopping.catalog.search' => 'shopping/catalog/search',
        'dev.ucp.shopping.catalog.lookup' => 'shopping/catalog/lookup',
        'dev.ucp.shopping.cart' => 'shopping/cart',
        'dev.ucp.shopping.checkout' => 'shopping/checkout',
        'dev.ucp.shopping.order' => 'shopping/order',
        'dev.ucp.shopping.discount' => 'shopping/extensions/discount',
        'dev.ucp.shopping.fulfillment' => 'shopping/extensions/fulfillment',
        'dev.ucp.shopping.buyer_consent' => 'shopping/extensions/buyer-consent',
        'dev.ucp.shopping.permalink' => 'permalink',
        'dev.ucp.common.identity_linking' => 'common/identity-linking',
        'dev.ucp.common.loyalty' => 'common/extensions/loyalty',
        'dev.ucp.common.location.search' => 'common/location/search',
        'dev.ucp.common.location.lookup' => 'common/location/lookup',
        'dev.ucp.common.payment.ap2_mandate' => 'payment/extensions/ap2-mandates',
        'dev.ucp.common.payment.authentication' => 'payment/extensions/authentication',
        'dev.ucp.common.payment.terms' => 'payment/extensions/terms',
        'dev.ucp.common.payment.split_payments' => 'payment/extensions/split-payments',
    ];

    /** @var array<string, string> */
    private const SPEC_PAGES_20260408 = [
        'dev.ucp.shopping.catalog.search' => 'catalog/search',
        'dev.ucp.shopping.catalog.lookup' => 'catalog/lookup',
        'dev.ucp.shopping.cart' => 'cart',
        'dev.ucp.shopping.checkout' => 'checkout',
        'dev.ucp.shopping.order' => 'order',
        'dev.ucp.shopping.discount' => 'discount',
        'dev.ucp.shopping.fulfillment' => 'fulfillment',
        'dev.ucp.shopping.buyer_consent' => 'buyer-consent',
        'dev.ucp.shopping.permalink' => 'permalink',
        'dev.ucp.common.identity_linking' => 'identity-linking',
        'dev.ucp.common.loyalty' => 'loyalty',
        'dev.ucp.shopping.ap2_mandate' => 'ap2-mandates',
    ];

    /**
     * @return array{spec: string, schema: string, extends: list<string>}
     */
    public static function describe(string $name, UcpProtocolVersion $version, bool $fulfillmentOnCatalog = false): array
    {
        $is0825 = $version === UcpProtocolVersion::V20260825;
        $pages = $is0825 ? self::SPEC_PAGES_20260825 : self::SPEC_PAGES_20260408;
        $page = $pages[$name] ?? 'overview';
        $extends = ($is0825 ? self::EXTENDS_20260825 : self::EXTENDS_20260408)[$name] ?? [];

        if ($is0825 && $fulfillmentOnCatalog && $name === 'dev.ucp.shopping.fulfillment') {
            $extends = [...$extends, ...self::FULFILLMENT_CATALOG_PARENTS];
        }

        return [
            'spec' => sprintf('https://ucp.dev/%s/specification/%s', $version->value, $page),
            'schema' => self::schemaUrl($name, $version),
            'extends' => $extends,
        ];
    }

    /**
     * `dev.ucp.shopping.catalog.search` lives at `schemas/shopping/catalog_search.json`: the
     * first segment after the authority is the directory, the rest joined with `_` is the file.
     */
    public static function schemaUrl(string $name, UcpProtocolVersion $version): string
    {
        $segments = explode('.', str_starts_with($name, 'dev.ucp.') ? substr($name, strlen('dev.ucp.')) : $name);
        $directory = array_shift($segments);

        return sprintf('https://ucp.dev/%s/schemas/%s/%s.json', $version->value, $directory, implode('_', $segments));
    }
}
