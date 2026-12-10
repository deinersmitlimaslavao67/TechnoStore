<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/autoload.php';

use App\Core\ExceptionHandler;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;

$request = Request::fromGlobals();
$router  = new Router();
$router->register('health', static function (): void {
    Response::json([
        'status'           => 'ok',
        'service'          => 'technostore-api',
        'php_version'      => PHP_VERSION,
        'pdo_mysql_loaded' => extension_loaded('pdo_mysql'),
        'timestamp'        => date('c'),
    ]);
}, ['GET']);

(new ExceptionHandler())->run(static fn() => $router->dispatch('health', $request));
