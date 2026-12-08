<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Capability;

final class MembershipTierBenefit
{
    public function __construct(
        public readonly string $id,
        public readonly string $description,
    ) {
        if (trim($id) === '' || trim($description) === '') {
            throw new \InvalidArgumentException('A tier benefit needs an id and a description.');
        }
    }
}
