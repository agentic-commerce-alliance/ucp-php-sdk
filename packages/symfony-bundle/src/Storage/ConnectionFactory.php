<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Storage;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;

/** @internal */
final class ConnectionFactory
{
    public static function create(string $dsn): Connection
    {
        $parser = new DsnParser([
            'sqlite' => 'pdo_sqlite',
            'postgres' => 'pdo_pgsql',
            'postgresql' => 'pdo_pgsql',
            'mysql' => 'pdo_mysql',
            'mariadb' => 'pdo_mysql',
        ]);

        return DriverManager::getConnection($parser->parse($dsn));
    }
}
