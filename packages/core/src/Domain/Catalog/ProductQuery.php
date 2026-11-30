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
final readonly class ProductQuery
{
    /**
     * @param list<SelectedOption> $selected
     * @param list<string>         $preferences
     */
    public function __construct(
        public string $id,
        public array $selected = [],
        public array $preferences = [],
        public ?SearchFilters $filters = null,
        public ?Context $context = null,
        public ?Signals $signals = null,
        public ?Attribution $attribution = null,
    ) {
        if (trim($id) === '') {
            throw new \InvalidArgumentException('A product query needs an id.');
        }
    }
}
