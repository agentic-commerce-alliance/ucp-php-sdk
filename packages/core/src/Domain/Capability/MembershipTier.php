<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Capability;

final class MembershipTier
{
    /**
     * @param list<MembershipTierBenefit> $benefits
     */
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly array $benefits = [],
    ) {
        if (trim($id) === '' || trim($name) === '') {
            throw new \InvalidArgumentException('A membership tier needs an id and a name.');
        }
    }
}
