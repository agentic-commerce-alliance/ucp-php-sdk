<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Checkout;

/**
 * One consent purpose. 2026-08-25 keys purposes by reverse-DNS name and carries `source`,
 * `description`, `links` and `segments`; 2026-04-08 has four boolean flags, which the codec maps to
 * purposes named `analytics`, `preferences`, `marketing` and `sale_of_data` without the extras.
 */
final readonly class ConsentPurpose
{
    /**
     * @param array<string, mixed>       $segments `segments` as sent, keyed by reverse-DNS name
     * @param list<Link>                 $links
     */
    public function __construct(
        public string $key,
        public bool $granted,
        public ?string $source = null,
        public ?string $description = null,
        public array $links = [],
        public array $segments = [],
    ) {
        if (trim($key) === '') {
            throw new \InvalidArgumentException('A consent purpose needs a key.');
        }
    }
}
