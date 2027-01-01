<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Service;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Service\ClockInterface;
use Ucp\Sdk\Service\DiagnosticLoggerInterface;
use Ucp\Sdk\Service\NullDiagnosticLogger;
use Ucp\Sdk\Service\SystemClock;

#[CoversClass(SystemClock::class)]
#[CoversClass(NullDiagnosticLogger::class)]
final class ClockAndLoggerTest extends TestCase
{
    #[Test]
    public function theSystemClockReportsTheCurrentTime(): void
    {
        $clock = new SystemClock();
        $before = new \DateTimeImmutable();

        $now = $clock->now();

        self::assertInstanceOf(ClockInterface::class, $clock);
        self::assertGreaterThanOrEqual($before, $now);
        self::assertLessThanOrEqual(new \DateTimeImmutable(), $now);
    }

    #[Test]
    public function theNullLoggerDiscardsEverything(): void
    {
        $logger = new NullDiagnosticLogger();

        $logger->log('warning', 'signature would have been refused', ['keyid' => 'agent-1']);

        self::assertInstanceOf(DiagnosticLoggerInterface::class, $logger);
    }
}
