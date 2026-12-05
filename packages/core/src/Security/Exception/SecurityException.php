<?php

declare(strict_types=1);

namespace Ucp\Sdk\Security\Exception;

use Ucp\Sdk\Error\UcpErrorCodeProviderInterface;

/**
 * Base of every failure the security layer raises.
 *
 * Each subclass names the code from the UCP error catalog it maps to. The HTTP status and the
 * JSON-RPC code come from {@see \Ucp\Sdk\Error\ProtocolErrorCatalog}, the one table every
 * transport renders from, so an exception cannot disagree with it.
 *
 * It does not extend {@see \Ucp\Sdk\Error\UcpProtocolException}: discovery and A2A code catch
 * that type to fall back or to pass a request on, and a security failure must not be swallowed
 * there.
 */
abstract class SecurityException extends \RuntimeException implements UcpErrorCodeProviderInterface
{
    /**
     * The UCP error catalog code, for example `signature_invalid`.
     */
    abstract public function ucpErrorCode(): string;
}
