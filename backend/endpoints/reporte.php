<?php

declare(strict_types=1);

ini_set('display_errors', '0');
date_default_timezone_set('America/Bogota');

require_once __DIR__ . '/../src/autoload.php';

use App\Controllers\ReportController;
use App\Core\Container;
use App\Core\ExceptionHandler;
use App\Core\Middleware\AdminMiddleware;
use App\Core\NativeSession;
use App\Core\Request;
use App\Core\Router;

NativeSession::start();

$container = Container::bootstrap();
$request   = Request::fromGlobals();
$router    = $container->get(Router::class);

$router->register(
    'download',
    static fn(array $params) => $container->get(ReportController::class)->download($params),
    ['GET'],
    [$container->get(AdminMiddleware::class)]
);

$container->get(ExceptionHandler::class)->run(
    static fn() => $router->dispatch('download', $request)
);
