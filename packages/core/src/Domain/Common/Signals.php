<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Common;

/**
 * Environment signals the platform observed about the buyer, keyed by reverse-DNS name
 * (`dev.ucp.buyer_ip`, `dev.ucp.user_agent`, `com.example.risk_score`). Businesses use them for
 * fraud checks; they are never an authority on identity.
 */
final class Signals
{
    /**
     * @param array<string, mixed> $values
     */
    public function __construct(public readonly array $values = [])
    {
    }

    public function buyerIp(): ?string
    {
        $value = $this->values['dev.ucp.buyer_ip'] ?? null;

        return is_string($value) ? $value : null;
    }

    public function userAgent(): ?string
    {
        $value = $this->values['dev.ucp.user_agent'] ?? null;

        return is_string($value) ? $value : null;
    }
}
