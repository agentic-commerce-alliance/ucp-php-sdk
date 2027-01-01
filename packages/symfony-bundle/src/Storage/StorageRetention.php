<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Storage;

/**
 * How long cleanup keeps what is past its use.
 *
 * @internal
 */
final class StorageRetention
{
    /**
     * @param int    $discoverySeconds      how long past their end discovery windows and backoffs are kept
     * @param string $retiredKey            ISO 8601 duration a retired signing key is kept for
     */
    public function __construct(
        public readonly int $discoverySeconds = 3600,
        public readonly string $retiredKey = 'P30D',
    ) {
    }
}
