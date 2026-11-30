<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Common;

/**
 * One action a business offers the platform, for example a 3DS challenge or an address check.
 *
 * @see Actions
 */
final readonly class ActionInstance
{
    /**
     * @param array<string, mixed> $config
     */
    public function __construct(
        public string $id,
        public array $config = [],
    ) {
        if ($id === '') {
            throw new \InvalidArgumentException('An action instance needs an id.');
        }
    }
}
