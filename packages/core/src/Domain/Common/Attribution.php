<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Common;

/**
 * Where the buyer came from: a free map of string tags (`utm_source`, `utm_campaign`, a partner
 * id). The spec fixes no keys; every value is a string.
 */
final class Attribution
{
    /**
     * @param array<string, string> $values
     */
    public function __construct(public readonly array $values = [])
    {
    }
}
