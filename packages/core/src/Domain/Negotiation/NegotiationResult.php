<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Negotiation;

use Ucp\Sdk\Domain\Profile\ProfileEntity;

/**
 * The outcome of intersecting a platform profile with this business's profile.
 */
final class NegotiationResult
{
    /**
     * @param array<string, NegotiatedCapability> $capabilities    keyed by capability name
     * @param array<string, list<ProfileEntity>>  $paymentHandlers the business's own advertised entries, for each handler name the platform can also use
     */
    public function __construct(
        public readonly string $protocolVersion,
        public readonly array $capabilities = [],
        public readonly array $paymentHandlers = [],
    ) {
    }

    public function has(string $capability): bool
    {
        return isset($this->capabilities[$capability]);
    }

    public function isEmpty(): bool
    {
        return $this->capabilities === [];
    }

    /**
     * The `ucp.capabilities` registry of a response: negotiated capabilities only, each with the
     * negotiated version, restricted to `$root` and the extensions that extend it when given.
     *
     * @return array<string, list<array{version: string}>>
     */
    public function responseCapabilities(?string $root = null): array
    {
        $selected = [];

        foreach ($this->capabilities as $name => $capability) {
            if ($root !== null && $name !== $root && ! in_array($root, $capability->business->extends, true)) {
                continue;
            }

            $selected[$name] = [['version' => $capability->version]];
        }

        return $selected;
    }
}
