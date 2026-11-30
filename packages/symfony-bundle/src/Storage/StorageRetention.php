<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Storage;

/**
 * How long cleanup keeps what is past its use.
 *
 * @internal
 */
final readonly class StorageRetention
{
    /**
     * @param int    $signatureNonceSeconds how long a seen signature stays remembered
     * @param int    $discoverySeconds      how long past their end discovery windows and backoffs are kept
     * @param string $retiredKey            ISO 8601 duration a retired signing key is kept for
     */
    public function __construct(
        public int $signatureNonceSeconds = 600,
        public int $discoverySeconds = 3600,
        public string $retiredKey = 'P30D',
    ) {
    }
}
