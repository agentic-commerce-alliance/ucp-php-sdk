<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Common;

/**
 * The person buying. Every member is optional; unknown members the platform sent are kept in
 * `$extensions` so a capability that extends the buyer (consent, loyalty) can still read them.
 */
final readonly class Buyer
{
    /**
     * @param array<string, mixed> $extensions
     */
    public function __construct(
        public ?string $firstName = null,
        public ?string $lastName = null,
        public ?string $email = null,
        public ?string $phoneNumber = null,
        public array $extensions = [],
    ) {
    }
}
