<?php

declare(strict_types=1);

namespace Ucp\Sdk\Error;

/**
 * A cart, checkout, order or product does not exist.
 *
 * This is a business outcome, not a transport failure: it renders as HTTP 200 with
 * `ucp.status = "error"` and a `not_found` message (conformance journey A4).
 */
final class ResourceNotFoundException extends UcpProtocolException
{
    public static function forResource(string $type, string $id, ?string $continueUrl = null): self
    {
        return new self(ProtocolErrorCode::NotFound, sprintf('%s "%s" was not found.', ucfirst($type), $id), $continueUrl);
    }
}
