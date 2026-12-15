<?php

/** The HTTP entry point, run as the router script of PHP's built-in server. */

declare(strict_types=1);

use App\Db\ImportRepository;
use App\Db\PreviewRepository;
use App\Logger\JsonLogger;
use App\Modules\Import\Router;
use App\Modules\Import\Service;
use App\Modules\Mcp\Router as McpRouter;
use App\Modules\Mcp\Tools;
use GuzzleHttp\Psr7\ServerRequest;

$connection = require __DIR__ . '/bootstrap.php';

$service = new Service(new ImportRepository($connection), new PreviewRepository($connection));

$path = (string) parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH);

if ($path === '/mcp') {
    $response = new McpRouter(new Tools($service), new JsonLogger())->handle(
        ServerRequest::fromGlobals()
    );

    http_response_code($response->getStatusCode());

    foreach ($response->getHeaders() as $name => $values) {
        header("{$name}: " . implode(', ', $values));
    }

    echo $response->getBody();

    return;
}

$router = new Router($service, new JsonLogger());

[$status, $headers, $body] = $router->handle(
    (string) $_SERVER['REQUEST_METHOD'],
    $path,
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
