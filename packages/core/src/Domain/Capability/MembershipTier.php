<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Capability;

final readonly class MembershipTier
{
    /**
     * @param list<MembershipTierBenefit> $benefits
     */
    public function __construct(
        public string $id,
        public string $name,
        public array $benefits = [],
    ) {
        if (trim($id) === '' || trim($name) === '') {
            throw new \InvalidArgumentException('A membership tier needs an id and a name.');
        }
    }
}
