<?php

declare(strict_types=1);

namespace Ucp\Sdk\Enum;

/**
 * Capability ids, as the `name` member of the pinned capability schemas spells them.
 *
 * Ids are the 2026-08-25 ones. Where 2026-04-08 named a capability differently, the older id is
 * a separate case (`Ap2MandateLegacy`) rather than a second spelling of the same case, because a
 * profile can only ever carry one of them.
 *
 * `dev.ucp.shopping.catalog` is deliberately absent: no release defines it. Catalog is the two
 * capabilities `catalog.search` and `catalog.lookup`.
 */
enum UcpCapability: string
{
    case CatalogSearch = 'dev.ucp.shopping.catalog.search';
    case CatalogLookup = 'dev.ucp.shopping.catalog.lookup';
    case Cart = 'dev.ucp.shopping.cart';
    case Checkout = 'dev.ucp.shopping.checkout';
    case Order = 'dev.ucp.shopping.order';
    case Discount = 'dev.ucp.shopping.discount';
    case Fulfillment = 'dev.ucp.shopping.fulfillment';
    case BuyerConsent = 'dev.ucp.shopping.buyer_consent';
    case Permalink = 'dev.ucp.shopping.permalink';
    case IdentityLinking = 'dev.ucp.common.identity_linking';
    case Loyalty = 'dev.ucp.common.loyalty';
    case LocationSearch = 'dev.ucp.common.location.search';
    case LocationLookup = 'dev.ucp.common.location.lookup';
    case PaymentAuthentication = 'dev.ucp.common.payment.authentication';
    case PaymentSplitPayments = 'dev.ucp.common.payment.split_payments';
    case PaymentTerms = 'dev.ucp.common.payment.terms';
    case PaymentAp2Mandate = 'dev.ucp.common.payment.ap2_mandate';
    /**
     * Defined only by 2026-08-25. The SDK ships no module for it, so no business serves it
     * through this package unless the host registers its own module.
     */
    case Ask = 'dev.ucp.common.ask';

    /**
     * The 2026-04-08 id of the AP2 mandate capability; 2026-08-25 moved it under `common.payment`.
     */
    case Ap2MandateLegacy = 'dev.ucp.shopping.ap2_mandate';
}
