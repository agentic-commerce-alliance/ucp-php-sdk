<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Negotiation;

/**
 * The `requires` object an extension schema declares. It does not select versions; it verifies
 * the versions already selected (spec "Version Requirements").
 */
final class VersionRequirements
{
    /**
     * @param array<string, VersionConstraint> $capabilities constraint per named capability
     */
    public function __construct(
        public readonly ?VersionConstraint $protocol = null,
        public readonly array $capabilities = [],
    ) {
    }
}
