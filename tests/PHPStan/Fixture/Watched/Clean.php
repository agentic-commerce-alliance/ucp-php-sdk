<?php

declare(strict_types=1);

namespace Ucp\Tests\PHPStan\Fixture\Watched;

final class Clean
{
    /**
     * @param list<string> $names
     */
    public function __construct(public readonly array $names = [])
    {
    }
}
