<?php

declare(strict_types=1);

namespace Ucp\Sdk\Error;

/**
 * Implemented by exceptions that know the UCP error code they stand for.
 *
 * Security and negotiation exceptions of other slices implement this instead of having to extend
 * `UcpProtocolException`; `ProtocolErrorCatalog::resolve()` looks the code up by its string.
 */
interface UcpErrorCodeProviderInterface extends \Throwable
{
    /**
     * The wire spelling of the code, e.g. `digest_mismatch`.
     */
    public function ucpErrorCode(): string;
}
