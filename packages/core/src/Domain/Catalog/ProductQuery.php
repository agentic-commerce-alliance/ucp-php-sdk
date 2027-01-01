<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Catalog;

use Ucp\Sdk\Domain\Common\Attribution;
use Ucp\Sdk\Domain\Common\Context;
use Ucp\Sdk\Domain\Common\Signals;

/**
 * `get_product`: one product with option availability for the options already selected.
 * `$preferences` names options in the order the buyer cares about them.
 */
final class ProductQuery
{
    /**
     * @param list<SelectedOption> $selected
     * @param list<string>         $preferences
     */
    public function __construct(
        public readonly string $id,
        public readonly array $selected = [],
        public readonly array $preferences = [],
        public readonly ?SearchFilters $filters = null,
        public readonly ?Context $context = null,
        public readonly ?Signals $signals = null,
        public readonly ?Attribution $attribution = null,
    ) {
        if (trim($id) === '') {
            throw new \InvalidArgumentException('A product query needs an id.');
        }
    }
}
