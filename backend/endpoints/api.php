<?php

declare(strict_types=1);

session_start();
require __DIR__ . '/../src/autoload.php';

use App\Core\Container;
use App\Core\ExceptionHandler;
use App\Core\Request;
use App\Core\Router;

$container = Container::bootstrap();
$request   = Request::fromGlobals();
$router    = $container->get(Router::class);

(require __DIR__ . '/routes.php')($router, $container, $request);

$container->get(ExceptionHandler::class)->run(
    static fn() => $router->dispatch($request->action(), $request)
);
