<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../src/autoload.php';

use App\Core\ExceptionHandler;
use App\Core\Response;
use App\Core\Router;

$router = new Router();
$router->register('health', function () {
    Response::json([
        'status'           => 'ok',
        'service'          => 'technostore-api',
        'php_version'      => PHP_VERSION,
        'pdo_mysql_loaded' => extension_loaded('pdo_mysql'),
        'timestamp'        => date('c'),
    ]);
});

(new ExceptionHandler())->run(fn() => $router->dispatch('health'));
