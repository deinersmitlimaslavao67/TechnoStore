<?php

declare(strict_types=1);

session_start();
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../config/config.php';

use App\Controllers\FeedbackController;
use App\Core\Database;
use App\Core\ExceptionHandler;
use App\Core\Response;
use App\Core\Router;
use App\Repository\Pdo\FeedbackRepository;
use App\Services\AuthService;
use App\Services\FeedbackService;
use App\Services\MailerService;

$db = Database::getConnection();
if (!($db instanceof PDO)) {
    Response::error('No se pudo conectar con la base de datos.', 500);
}

$feedbackController = new FeedbackController(
    new FeedbackService(new FeedbackRepository($db)),
    new AuthService(new MailerService($db))
);

$action = (string) ($_GET['action'] ?? '');
$method = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');

$router = new Router();
$router->register('list', function () use ($method, $feedbackController) {
    if ($method !== 'GET') {
        Response::error('Método no permitido.', 405);
    }
    $feedbackController->list();
});
$router->register('submit', function () use ($method, $feedbackController) {
    if ($method !== 'POST') {
        Response::error('Método no permitido.', 405);
    }
    $input = json_decode((string) file_get_contents('php://input'), true);
    if (!is_array($input)) {
        Response::error('Solicitud no válida.', 400);
    }
    $feedbackController->submit($input);
});
$router->register('status', function () use ($method, $feedbackController) {
    if ($method !== 'POST') {
        Response::error('Método no permitido.', 405);
    }
    $input = json_decode((string) file_get_contents('php://input'), true);
    if (!is_array($input)) {
        Response::error('Solicitud no válida.', 400);
    }
    $feedbackController->updateStatus($input);
});

(new ExceptionHandler())->run(fn() => $router->dispatch($action));
