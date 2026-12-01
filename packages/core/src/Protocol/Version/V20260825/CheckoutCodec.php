<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol\Version\V20260825;

use Ucp\Sdk\Protocol\Version\Checkout\AbstractCheckoutCodec;
use Ucp\Sdk\Protocol\Version\Checkout\CheckoutWireStyle;

/**
 * Checkout wire codec of UCP 2026-08-25.
 */
final readonly class CheckoutCodec extends AbstractCheckoutCodec
{
    public function __construct()
    {
        parent::__construct(CheckoutWireStyle::v20260825(), new CommonCodec());
    }
}
