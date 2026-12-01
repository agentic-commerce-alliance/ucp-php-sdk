<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Checkout;

/**
 * The `actions` map of a checkout: reverse-DNS action type to its outstanding instances.
 */
final class Actions
{
    /**
     * @param list<Action> $actions
     */
    public function __construct(public readonly array $actions = [])
    {
    }

    public function isEmpty(): bool
    {
        return $this->actions === [];
    }

    /**
     * @return array<string, list<Action>> instances grouped by type, in first-seen order
     */
    public function byType(): array
    {
        $grouped = [];
        foreach ($this->actions as $action) {
            $grouped[$action->type][] = $action;
        }

        return $grouped;
    }
}
