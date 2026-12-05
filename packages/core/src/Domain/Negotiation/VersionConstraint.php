<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Negotiation;

/**
 * An inclusive `min`, and optional inclusive `max`, over dated versions (`ucp.json#/$defs/version_constraint`).
 */
final class VersionConstraint
{
    public function __construct(public readonly string $min, public readonly ?string $max = null)
    {
        foreach (array_filter([$min, $max]) as $version) {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $version) !== 1) {
                throw new \InvalidArgumentException(sprintf('"%s" is not a UCP version date.', $version));
            }
        }
    }

    public function accepts(string $version): bool
    {
        // ISO dates order lexicographically, which is also how the spec orders them.
        return $version >= $this->min && ($this->max === null || $version <= $this->max);
    }
}
