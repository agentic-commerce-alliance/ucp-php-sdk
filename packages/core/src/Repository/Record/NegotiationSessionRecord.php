<?php

declare(strict_types=1);

namespace Ucp\Sdk\Repository\Record;

final readonly class NegotiationSessionRecord
{
    /**
     * @param list<string> $activeCapabilities
     * @param list<string> $paymentHandlerIds
     * @param int|null $lastUsedAt Unix timestamp
     */
    public function __construct(
        public string $id,
        public string $platformProfileUri,
        public string $protocolVersion,
        public array $activeCapabilities,
        public array $paymentHandlerIds = [],
        public ?int $lastUsedAt = null,
    ) {
    }
}
