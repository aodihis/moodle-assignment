<?php

/** Shared by the entry points: loads the classes and returns the connection the environment names. */

declare(strict_types=1);

use App\Db\Connection;

require __DIR__ . '/../vendor/autoload.php';

return Connection::create(
    (string) getenv('DB_HOST'),
    (string) getenv('DB_NAME'),
    (string) getenv('DB_USER'),
    (string) getenv('DB_PASSWORD')
);
