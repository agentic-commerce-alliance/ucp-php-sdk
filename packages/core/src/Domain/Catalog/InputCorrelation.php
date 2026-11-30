<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Catalog;

/**
 * Ties a lookup result variant to the identifier that requested it, so a platform that asked for
 * several ids can tell which variant answers which. `$match` is `exact` or `featured`.
 */
final readonly class InputCorrelation
{
    public function __construct(
        public string $id,
        public ?string $match = null,
    ) {
    }
}
