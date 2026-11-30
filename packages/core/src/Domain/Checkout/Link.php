<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Checkout;

/**
 * `common/types/link.json` (privacy policy, terms of service, ...). Shared type: a candidate to move into `Domain\Common`.
 */
final readonly class Link
{
    public function __construct(
        public string $type,
        public string $url,
        public ?string $title = null,
    ) {
    }
}
