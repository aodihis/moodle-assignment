<?php

declare(strict_types=1);

namespace App\Db;

use PDO;
use SensitiveParameter;

final class Connection
{
    public static function create(
        string $host,
        string $database,
        string $user,
        #[SensitiveParameter]
        string $password,
        int $port = 5432,
    ): PDO {
        return new PDO("pgsql:host={$host};port={$port};dbname={$database}", $user, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
}
