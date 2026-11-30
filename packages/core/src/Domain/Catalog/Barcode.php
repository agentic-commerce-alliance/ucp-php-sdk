<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Catalog;

/**
 * A barcode of a variant: `$type` is `UPC`, `EAN`, `GTIN` or similar, `$value` the code itself.
 */
final readonly class Barcode
{
    public function __construct(
        public string $type,
        public string $value,
    ) {
    }
}
