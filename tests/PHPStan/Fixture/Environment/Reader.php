<?php

declare(strict_types=1);

namespace Ucp\Tests\PHPStan\Fixture\Environment;

final class Reader
{
    public function baseUri(): mixed
    {
        return $_ENV['BASE_URI'] ?? $_SERVER['BASE_URI'] ?? getenv('BASE_URI');
    }
}
