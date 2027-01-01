<?php

declare(strict_types=1);

namespace Ucp\Sdk\Service;

/**
 * Where the SDK reports what it did not fail on: a signature that would have been refused under
 * `SignaturePolicy::Log`, a discovery backoff, a webhook retry.
 *
 * This is deliberately not PSR-3, so `ucp-php-sdk/core` can stay free of Composer packages. The
 * levels are the PSR-3 level names and the shape is `LoggerInterface::log()`, so the bundle's
 * bridge is a one-line delegation.
 */
interface DiagnosticLoggerInterface
{
    /**
     * @param 'debug'|'info'|'notice'|'warning'|'error' $level
     * @param array<string, mixed>                      $context
     */
    public function log(string $level, string $message, array $context = []): void;
}
