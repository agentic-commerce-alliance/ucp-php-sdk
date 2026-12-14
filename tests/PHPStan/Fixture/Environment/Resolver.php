<?php

declare(strict_types=1);

namespace Ucp\Tests\PHPStan\Fixture\Environment;

final class Resolver
{
    public static function string(string $name): mixed
    {
        $value = getenv($name);

        return $value !== false ? $value : ($_ENV[$name] ?? $_SERVER[$name] ?? null);
    }
}
