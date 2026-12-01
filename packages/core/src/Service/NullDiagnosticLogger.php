<?php

declare(strict_types=1);

namespace Ucp\Sdk\Service;

final class NullDiagnosticLogger implements DiagnosticLoggerInterface
{
    public function log(string $level, string $message, array $context = []): void
    {
    }
}
