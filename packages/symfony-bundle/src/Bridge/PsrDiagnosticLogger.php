<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Bridge;

use Psr\Log\LoggerInterface;
use Ucp\Sdk\Service\DiagnosticLoggerInterface;

/**
 * Adapts a PSR-3 logger to the SDK's {@see DiagnosticLoggerInterface}.
 */
final readonly class PsrDiagnosticLogger implements DiagnosticLoggerInterface
{
    public function __construct(private ?LoggerInterface $logger = null)
    {
    }

    public function log(string $level, string $message, array $context = []): void
    {
        $this->logger?->log($level, $message, $context);
    }
}
