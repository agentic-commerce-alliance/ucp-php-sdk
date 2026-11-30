<?php

declare(strict_types=1);

namespace Ucp\Sdk\Service;

final readonly class SystemClock implements ClockInterface
{
    public function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable();
    }
}
