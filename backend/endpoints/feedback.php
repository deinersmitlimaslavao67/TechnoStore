<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/autoload.php';

use App\Controllers\FeedbackController;
use App\Core\Kernel;
use App\Core\Middleware\AdminMiddleware;
use App\Core\Middleware\AuthMiddleware;
use App\Core\Middleware\CsrfMiddleware;
use App\Core\Router;

$kernel = Kernel::boot();
$action = (string) $kernel->request()->query('action', '');

$kernel->handle(static function (Router $router): void {
    $router->register('list', [FeedbackController::class, 'list'], ['GET'], [AdminMiddleware::class]);
    $router->register('submit', [FeedbackController::class, 'submit'], ['POST'], [CsrfMiddleware::class, AuthMiddleware::class]);
    $router->register('status', [FeedbackController::class, 'updateStatus'], ['POST'], [CsrfMiddleware::class, AdminMiddleware::class]);
}, $action);
