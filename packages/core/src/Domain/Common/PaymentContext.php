<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Common;

/**
 * A payment handler the platform can use, and optionally the instrument types it can use there.
 */
final class PaymentContext
{
    /**
     * @param list<string> $types
     */
    public function __construct(
        public readonly string $handler,
        public readonly array $types = [],
    ) {
    }
}
