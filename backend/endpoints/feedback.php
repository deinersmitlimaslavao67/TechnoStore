<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/autoload.php';

use App\Controllers\FeedbackController;
use App\Core\Container;
use App\Core\ExceptionHandler;
use App\Core\Middleware\AdminMiddleware;
use App\Core\Middleware\AuthMiddleware;
use App\Core\Middleware\CsrfMiddleware;
use App\Core\NativeSession;
use App\Core\Request;
use App\Core\Router;
use App\Domain\Exception\ValidationException;

NativeSession::start();

$container = Container::bootstrap();
$request   = Request::fromGlobals();
$router    = $container->get(Router::class);
$action    = (string) $request->query('action', '');

$csrf    = $container->get(CsrfMiddleware::class);
$authMw  = $container->get(AuthMiddleware::class);
$adminMw = $container->get(AdminMiddleware::class);

$router->register('list', static function () use ($container): void {
    $container->get(FeedbackController::class)->list();
}, ['GET'], [$adminMw]);

$router->register('submit', static function () use ($container, $request): void {
    $input = $request->json();
    if (empty($input)) {
        throw new ValidationException('Solicitud no válida.');
    }
    $container->get(FeedbackController::class)->submit($input);
}, ['POST'], [$csrf, $authMw]);

$router->register('status', static function () use ($container, $request): void {
    $input = $request->json();
    if (empty($input)) {
        throw new ValidationException('Solicitud no válida.');
    }
    $container->get(FeedbackController::class)->updateStatus($input);
}, ['POST'], [$csrf, $adminMw]);

$container->get(ExceptionHandler::class)->run(static fn() => $router->dispatch($action, $request));
