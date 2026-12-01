<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol\Version\V20260408;

use Ucp\Sdk\Protocol\Version\Shared\OrderDocumentEncoder;
use Ucp\Sdk\Protocol\Version\Shared\OrderWireEncoder;

/**
 * Encodes an `Order` as the UCP 2026-04-08 `shopping/order.json` document.
 */
final class OrderCodec extends OrderWireEncoder
{
    public function __construct()
    {
        parent::__construct(new OrderDocumentEncoder(false, new CommonCodec()));
    }
}
