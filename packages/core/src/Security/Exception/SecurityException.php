<?php

declare(strict_types=1);

namespace Ucp\Sdk\Security\Exception;

use Ucp\Sdk\Error\UcpErrorCodeProviderInterface;

/**
 * Base of every failure the security layer raises.
 *
 * Each subclass names the code from the UCP error catalog it maps to and the HTTP status that
 * code is served with, so the transport layer can render the envelope without a lookup table
 * of its own.
 */
abstract class SecurityException extends \RuntimeException implements UcpErrorCodeProviderInterface
{
    /**
     * The UCP error catalog code, for example `signature_invalid`.
     */
    abstract public function ucpErrorCode(): string;

    /**
     * @return positive-int
     */
    abstract public function httpStatus(): int;
}
