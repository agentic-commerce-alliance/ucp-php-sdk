<?php

declare(strict_types=1);

namespace Ucp\Sdk\Service;

/**
 * The current time, behind a seam so signature timestamps, TTLs and expiry can be tested
 * deterministically.
 */
interface ClockInterface
{
    public function now(): \DateTimeImmutable;
}
