<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Catalog;

/**
 * Ties a lookup result variant to the identifier that requested it, so a platform that asked for
 * several ids can tell which variant answers which. `$match` is `exact` or `featured`.
 */
final class InputCorrelation
{
    public function __construct(
        public readonly string $id,
        public readonly ?string $match = null,
    ) {
    }
}
