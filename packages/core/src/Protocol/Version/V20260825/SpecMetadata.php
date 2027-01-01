<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol\Version\V20260825;

use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Protocol\ProtocolSpecMetadata;

/**
 * The places where UCP 2026-08-25 differs from 2026-04-08 on the wire, as pinned in
 * `resources/schema/pinned/2026-08-25`.
 */
final class SpecMetadata
{
    public static function create(): ProtocolSpecMetadata
    {
        return new ProtocolSpecMetadata(
            UcpProtocolVersion::V20260825,
            'https://ucp.dev/2026-08-25/specification/overview/',
            // schemas/profile.json lists keys under `keys` only.
            'keys',
            // schemas/shopping/cart.json: `id` is `ucp_request: omit`, the cart id travels in the path.
            false,
            // signatures.md: `Signature-Agent` is a structured-field dictionary bound with `;key="<label>"`.
            'dictionary',
            ['ES384', 'EdDSA'],
            // schemas/common/payment/ap2_mandate.json lives under dev.ucp.common.payment.
            'dev.ucp.common.payment.',
        );
    }
}
