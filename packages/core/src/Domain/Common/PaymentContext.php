<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Common;

/**
 * A payment handler the platform can use, and optionally the instrument types it can use there.
 */
final readonly class PaymentContext
{
    /**
     * @param list<string> $types
     */
    public function __construct(
        public string $handler,
        public array $types = [],
    ) {
    }
}
