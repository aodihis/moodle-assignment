<?php

declare(strict_types=1);

use App\Db\Connection;
use App\Db\Migrations;
use Doctrine\Migrations\Tools\Console\ConsoleRunner;

require __DIR__ . '/../vendor/autoload.php';

$connection = Connection::create(
    (string) getenv('DB_HOST'),
    (string) getenv('DB_NAME'),
    (string) getenv('DB_USER'),
    (string) getenv('DB_PASSWORD')
);

ConsoleRunner::run([], Migrations::factory($connection));
