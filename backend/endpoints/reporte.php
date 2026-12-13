<?php

declare(strict_types=1);

ini_set('display_errors', '0');
date_default_timezone_set('America/Bogota');

require_once __DIR__ . '/../src/autoload.php';

use App\Controllers\ReportController;
use App\Core\Kernel;
use App\Core\Middleware\AdminMiddleware;
use App\Core\Router;

Kernel::boot()->handle(static function (Router $router): void {
    $router->register('download', [ReportController::class, 'download'], ['GET'], [AdminMiddleware::class]);
}, 'download');
