<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Capability;

final readonly class MembershipTierBenefit
{
    public function __construct(
        public string $id,
        public string $description,
    ) {
        if (trim($id) === '' || trim($description) === '') {
            throw new \InvalidArgumentException('A tier benefit needs an id and a description.');
        }
    }
}
