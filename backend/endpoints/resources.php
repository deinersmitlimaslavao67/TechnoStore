<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/autoload.php';

use App\Controllers\ResourceController;
use App\Core\Kernel;
use App\Core\Router;

Kernel::boot(false)->handle(static function (Router $router): void {
    $router->register('list', [ResourceController::class, 'listResources'], ['GET']);
}, 'list');
