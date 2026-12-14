<?php

declare(strict_types=1);

namespace App\Db;

use Doctrine\DBAL\Connection as DbalConnection;
use Doctrine\DBAL\DriverManager;
use SensitiveParameter;

final class Connection
{
    public static function create(
        string $host,
        string $database,
        string $user,
        #[SensitiveParameter]
        string $password,
        int $port = 5432
    ): DbalConnection {
        return DriverManager::getConnection([
            'driver' => 'pdo_pgsql',
            'host' => $host,
            'port' => $port,
            'dbname' => $database,
            'user' => $user,
            'password' => $password
        ]);
    }
}
