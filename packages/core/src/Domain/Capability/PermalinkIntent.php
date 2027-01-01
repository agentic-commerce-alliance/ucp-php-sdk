<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Capability;

/**
 * A browser-addressable shopping intent after the Business endpoint parsed it. The permalink
 * defines no shopping-state fields of its own: `$fields` maps UCP field paths without the
 * leading slash (`buyer/email`, `context/postal_code`, `discounts/codes/0`) onto their values,
 * and the provider resolves them against its active schemas.
 */
final class PermalinkIntent
{
    /**
     * @param list<PermalinkItem>   $items
     * @param array<string, string> $fields     UCP field path (no leading slash) to value
     * @param string|null           $continueTo validated root-relative destination preference
     */
    public function __construct(
        public readonly array $items = [],
        public readonly array $fields = [],
        public readonly ?string $continueTo = null,
    ) {
    }
}
