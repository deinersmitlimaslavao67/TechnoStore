<?php

declare(strict_types=1);

session_start();
header('Content-Type: application/json; charset=utf-8');
require __DIR__ . '/../src/autoload.php';

use App\Core\Container;
use App\Core\ExceptionHandler;
use App\Core\Router;

$container = Container::bootstrap();
$router = $container->get(Router::class);
$input = $_POST + $_GET;

(require __DIR__ . '/routes.php')($router, $container, $input);

$container->get(ExceptionHandler::class)->run(
    static fn() => $router->dispatch((string) ($input['action'] ?? ''), $input)
);
