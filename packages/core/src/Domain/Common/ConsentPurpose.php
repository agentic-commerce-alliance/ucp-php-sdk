<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Common;

/**
 * One consent purpose. 2026-08-25 keys purposes by reverse-DNS name and carries `source`,
 * `description`, `links` and `segments`; 2026-04-08 has four boolean flags, which the codec maps to
 * purposes named `analytics`, `preferences`, `marketing` and `sale_of_data` without the extras.
 */
final class ConsentPurpose
{
    /**
     * @param array<string, mixed>       $segments `segments` as sent, keyed by reverse-DNS name
     * @param list<Link>                 $links
     */
    public function __construct(
        public readonly string $key,
        public readonly bool $granted,
        public readonly ?string $source = null,
        public readonly ?string $description = null,
        public readonly array $links = [],
        public readonly array $segments = [],
    ) {
        if (trim($key) === '') {
            throw new \InvalidArgumentException('A consent purpose needs a key.');
        }
    }
}
