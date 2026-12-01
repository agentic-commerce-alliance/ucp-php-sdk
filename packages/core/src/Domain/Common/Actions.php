<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Common;

/**
 * The `actions` member of cart, checkout and catalog responses: a map from a reverse-DNS action
 * key to the instances the business offers for it.
 */
final class Actions
{
    /**
     * @param array<string, list<ActionInstance>> $byKey
     */
    public function __construct(public readonly array $byKey = [])
    {
        foreach ($byKey as $key => $instances) {
            if ($instances === []) {
                throw new \InvalidArgumentException(sprintf('Action "%s" needs at least one instance.', $key));
            }
        }
    }

    public function isEmpty(): bool
    {
        return $this->byKey === [];
    }
}
