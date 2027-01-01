<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol\Version\V20260825;

use Ucp\Sdk\Protocol\Version\Shared\AbstractCatalogCodec;

/**
 * Catalog operations on the wire for UCP 2026-08-25.
 */
final class CatalogCodec extends AbstractCatalogCodec
{
    public function __construct(CommonCodec $common = new CommonCodec())
    {
        parent::__construct($common);
    }
}
