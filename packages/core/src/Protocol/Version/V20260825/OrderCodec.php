<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol\Version\V20260825;

use Ucp\Sdk\Internal\Wire\OrderDocumentEncoder;
use Ucp\Sdk\Internal\Wire\OrderWireEncoder;

/**
 * Encodes an `Order` as the UCP 2026-08-25 `shopping/order.json` document.
 */
final readonly class OrderCodec extends OrderWireEncoder
{
    public function __construct()
    {
        parent::__construct(new OrderDocumentEncoder(true, new CommonCodec()));
    }
}
