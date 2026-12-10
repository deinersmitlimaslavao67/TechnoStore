<?php

declare(strict_types=1);

session_start();

require_once __DIR__ . '/../src/autoload.php';

use App\Controllers\FeedbackController;
use App\Core\Container;
use App\Core\ExceptionHandler;
use App\Core\Request;
use App\Core\Router;
use App\Domain\Exception\ValidationException;

$container = Container::bootstrap();
$request   = Request::fromGlobals();
$router    = $container->get(Router::class);
$action    = (string) $request->query('action', '');

$router->register('list', static function () use ($container): void {
    $container->get(FeedbackController::class)->list();
}, ['GET']);

$router->register('submit', static function () use ($container, $request): void {
    $input = $request->json();
    if (empty($input)) {
        throw new ValidationException('Solicitud no válida.');
    }
    $container->get(FeedbackController::class)->submit($input);
}, ['POST']);

$router->register('status', static function () use ($container, $request): void {
    $input = $request->json();
    if (empty($input)) {
        throw new ValidationException('Solicitud no válida.');
    }
    $container->get(FeedbackController::class)->updateStatus($input);
}, ['POST']);

$container->get(ExceptionHandler::class)->run(static fn() => $router->dispatch($action, $request));
