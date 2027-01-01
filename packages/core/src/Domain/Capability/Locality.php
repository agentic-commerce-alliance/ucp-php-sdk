<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Capability;

/**
 * A coarse area (`common/types/locality.json`): country, region and postal code. Members the schema
 * does not name arrive in `$extensions` unchanged.
 */
final class Locality
{
    /**
     * @param array<string, mixed> $extensions
     */
    public function __construct(
        public readonly ?string $addressCountry = null,
        public readonly ?string $addressRegion = null,
        public readonly ?string $postalCode = null,
        public readonly array $extensions = [],
    ) {
    }
}
