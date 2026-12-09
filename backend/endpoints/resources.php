<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../src/autoload.php';

use App\Controllers\ResourceController;
use App\Core\ExceptionHandler;
use App\Core\Router;
use App\Services\ResourcesService;

$resourceController = new ResourceController(new ResourcesService());

$router = new Router();
$router->register('list', fn() => $resourceController->listResources());

(new ExceptionHandler())->run(fn() => $router->dispatch('list'));
