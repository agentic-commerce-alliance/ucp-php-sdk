<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol\Version\V20260408;

use Ucp\Sdk\Protocol\Version\Shared\AbstractCartCodec;

/**
 * Cart operations on the wire for UCP 2026-04-08.
 */
final class CartCodec extends AbstractCartCodec
{
    public function __construct(CommonCodec $common = new CommonCodec())
    {
        parent::__construct($common);
    }
}
