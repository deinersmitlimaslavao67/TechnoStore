<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/autoload.php';

use App\Controllers\ResourceController;
use App\Core\ExceptionHandler;
use App\Core\Request;
use App\Core\Router;
use App\Services\ResourcesService;

$request            = Request::fromGlobals();
$resourceController = new ResourceController(new ResourcesService());

$router = new Router();
$router->register('list', static fn() => $resourceController->listResources($request), ['GET']);

(new ExceptionHandler())->run(static fn() => $router->dispatch('list', $request));
