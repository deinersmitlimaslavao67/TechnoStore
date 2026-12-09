<?php

declare(strict_types=1);

session_start();
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../src/autoload.php';

use App\Controllers\FeedbackController;
use App\Core\Container;
use App\Core\ExceptionHandler;
use App\Core\Response;
use App\Core\Router;

$container = Container::bootstrap();
$router = $container->get(Router::class);
$action = (string) ($_GET['action'] ?? '');
$method = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');

$router->register('list', static function () use ($method, $container): void {
    if ($method !== 'GET') {
        Response::error('Método no permitido.', 405);
    }
    $container->get(FeedbackController::class)->list();
});
$router->register('submit', static function () use ($method, $container): void {
    if ($method !== 'POST') {
        Response::error('Método no permitido.', 405);
    }
    $input = json_decode((string) file_get_contents('php://input'), true);
    if (!is_array($input)) {
        Response::error('Solicitud no válida.', 400);
    }
    $container->get(FeedbackController::class)->submit($input);
});
$router->register('status', static function () use ($method, $container): void {
    if ($method !== 'POST') {
        Response::error('Método no permitido.', 405);
    }
    $input = json_decode((string) file_get_contents('php://input'), true);
    if (!is_array($input)) {
        Response::error('Solicitud no válida.', 400);
    }
    $container->get(FeedbackController::class)->updateStatus($input);
});

$container->get(ExceptionHandler::class)->run(static fn() => $router->dispatch($action));
