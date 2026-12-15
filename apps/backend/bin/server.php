<?php

/** The HTTP entry point, run as the router script of PHP's built-in server. */

declare(strict_types=1);

use App\Db\ImportRepository;
use App\Db\PreviewRepository;
use App\Logger\JsonLogger;
use App\Modules\Import\Router;
use App\Modules\Import\Service;

$connection = require __DIR__ . '/bootstrap.php';

$router = new Router(
    new Service(new ImportRepository($connection), new PreviewRepository($connection)),
    new JsonLogger()
);

[$status, $headers, $body] = $router->handle(
    (string) $_SERVER['REQUEST_METHOD'],
    (string) parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH),
    $_GET,
    $_FILES
);

http_response_code($status);

foreach ($headers as $name => $value) {
    header("{$name}: {$value}");
}

$out = fopen('php://output', mode: 'wb');

if ($out !== false) {
    $body($out);
}
