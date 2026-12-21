<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol\Version\V20260408;

use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Protocol\ProtocolSpecMetadata;

/**
 * The places where UCP 2026-04-08 differs from 2026-08-25 on the wire, as pinned in
 * `resources/schema/pinned/2026-04-08`.
 */
final class SpecMetadata
{
    public static function create(): ProtocolSpecMetadata
    {
        return new ProtocolSpecMetadata(
            UcpProtocolVersion::V20260408,
            'https://ucp.dev/2026-04-08/specification/overview/',
            // discovery/profile_schema.json: `signing_keys` is canonical, `keys` is also accepted.
            'signing_keys',
            // schemas/shopping/cart.json: `id` is `ucp_request: {create: omit, update: required}`.
            true,
            // signatures.md: the same `Signature-Agent` dictionary as 2026-08-25.
            'dictionary',
            ['ES384', 'EdDSA'],
            // schemas/shopping/ap2_mandate.json: payment extensions live under dev.ucp.shopping.
            'dev.ucp.shopping.',
        );
    }
}
