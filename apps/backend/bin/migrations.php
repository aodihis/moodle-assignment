<?php

declare(strict_types=1);

use App\Db\Migrations;
use Doctrine\Migrations\Tools\Console\ConsoleRunner;

$connection = require __DIR__ . '/bootstrap.php';

ConsoleRunner::run([], Migrations::factory($connection));
