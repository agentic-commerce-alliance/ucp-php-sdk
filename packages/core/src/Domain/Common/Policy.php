<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Common;

/**
 * A policy that applies to what the buyer sees, such as returns, shipping or privacy. `$type` is
 * a reverse-DNS id (`dev.ucp.policy.return`); `$appliesTo` lists the JSON paths it covers.
 */
final readonly class Policy
{
    /**
     * @param list<string>         $appliesTo
     * @param array<string, mixed> $extensions
     */
    public function __construct(
        public string $type,
        public Description $description,
        public array $appliesTo = [],
        public ?string $url = null,
        public array $extensions = [],
    ) {
        if (trim($type) === '') {
            throw new \InvalidArgumentException('A policy needs a type.');
        }
    }
}
