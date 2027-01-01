<?php

declare(strict_types=1);

namespace Ucp\Sdk\Security;

/**
 * Internal control flow for {@see SdJwtMandateVerifier}: carries an AP2 error code to the
 * single place that turns it into a result.
 *
 * @internal
 */
final class MandateRejected extends \RuntimeException
{
    public function __construct(public readonly string $failureCode, string $reason)
    {
        parent::__construct($reason);
    }

    public static function signature(string $reason): self
    {
        return new self('mandate_invalid_signature', $reason);
    }
}
