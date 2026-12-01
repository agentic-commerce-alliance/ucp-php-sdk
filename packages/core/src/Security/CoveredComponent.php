<?php

declare(strict_types=1);

namespace Ucp\Sdk\Security;

/**
 * One covered component of a signature, as the peer wrote it.
 *
 * The identifier is kept verbatim because it is what goes into the signature base: RFC 9421
 * section 2.5 serialises the line from the same text that appears in `Signature-Input`.
 *
 * @internal
 */
final class CoveredComponent
{
    /**
     * @param array<string, string|true> $parameters
     */
    public function __construct(
        public readonly string $name,
        public readonly array $parameters,
        public readonly string $identifier,
    ) {
    }

    public function key(): ?string
    {
        $key = $this->parameters['key'] ?? null;

        return is_string($key) ? StructuredFields::unquote($key) : null;
    }

    public function isRequestBound(): bool
    {
        return ($this->parameters['req'] ?? false) === true;
    }
}
